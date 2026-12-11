import { Injectable, computed, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { SwPush } from '@angular/service-worker';
import { firstValueFrom, take } from 'rxjs';
import { API_URL } from './config';
import { Install } from './install';

/** off: se pueden activar · on: ya llegan a este celular · blocked: el cliente las bloqueó · unsupported: este navegador no puede. */
export type PushState = 'unsupported' | 'blocked' | 'off' | 'on';

/**
 * Notificaciones push de la APP (fase 6, CU-09). Son las del navegador (Web
 * Push), sin app de tienda: en Android funcionan desde Chrome, y en iPhone
 * (iOS 16.4 o más) con la APP agregada a la pantalla de inicio. El service
 * worker de Angular las muestra aunque la APP esté cerrada y, al tocarlas,
 * abre la APP. Solo funcionan con el build de producción y HTTPS (o localhost).
 */
@Injectable({
  providedIn: 'root',
})
export class Push {
  private swPush = inject(SwPush);
  private http = inject(HttpClient);
  private install = inject(Install);

  /** URL de este navegador en su servicio de push, si ya activó los avisos; al cerrar sesión se borra del servidor. */
  readonly endpoint = signal<string | null>(null);
  private readonly permission = signal(typeof Notification === 'undefined' ? 'denied' : Notification.permission);

  /** Avisos que llegan con la APP abierta: sirven para recargar lo que se ve. */
  readonly messages = this.swPush.messages;

  readonly state = computed<PushState>(() => {
    if (!this.swPush.isEnabled || !('PushManager' in window)) return 'unsupported';
    if (this.permission() === 'denied') return 'blocked';
    return this.endpoint() ? 'on' : 'off';
  });

  /** En iPhone, el navegador no tiene notificaciones hasta que la APP se instala. */
  readonly needsInstall = computed(() => this.install.isIos && !this.install.installed());

  constructor() {
    this.swPush.subscription.subscribe((subscription) => this.endpoint.set(subscription?.endpoint ?? null));
  }

  /** Pide el permiso y registra este celular en el servidor. Se llama directo del botón: el iPhone exige que sea en la misma pulsación. */
  async enable(serverKey: string): Promise<void> {
    const permission = await Notification.requestPermission();
    this.permission.set(permission);
    if (permission !== 'granted') return;

    const subscription = await this.swPush.requestSubscription({ serverPublicKey: serverKey });
    await firstValueFrom(this.http.post(`${API_URL}/client/push-subscriptions`, subscription.toJSON()));
    this.endpoint.set(subscription.endpoint);
  }

  /** Al abrir la APP con sesión: si este navegador ya tenía los avisos activados, que ahora le lleguen a esta cuenta. */
  sync(): void {
    if (!this.swPush.isEnabled) return;
    this.swPush.subscription.pipe(take(1)).subscribe((subscription) => {
      if (subscription) {
        this.http.post(`${API_URL}/client/push-subscriptions`, subscription.toJSON()).subscribe({ error: () => {} });
      }
    });
  }
}
