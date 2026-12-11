import { Injectable, computed, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { SwPush } from '@angular/service-worker';
import { firstValueFrom, take } from 'rxjs';
import { API_URL } from './config';

/** off: se pueden activar · on: ya llegan a este celular · blocked: se bloquearon en el navegador · unsupported: este navegador no puede. */
export type PushState = 'unsupported' | 'blocked' | 'off' | 'on';

/**
 * Avisos push de la APP del negocio (fase 8): cita nueva, producto por
 * agotarse, aviso de un trabajador, recordatorio de cita y mensualidad por
 * vencer. Igual que en la APP del cliente (frontend-cliente/src/app/core/push.ts):
 * Web Push con el service worker de Angular, sin app de tienda. Solo funcionan
 * con el build de producción y HTTPS; en iPhone (iOS 16.4 o más), con la APP
 * agregada a la pantalla de inicio.
 */
@Injectable({
  providedIn: 'root',
})
export class Push {
  private swPush = inject(SwPush);
  private http = inject(HttpClient);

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

  constructor() {
    this.swPush.subscription.subscribe((subscription) => this.endpoint.set(subscription?.endpoint ?? null));
  }

  /** Pide el permiso y registra este celular en el servidor. Se llama directo del botón: el iPhone exige que sea en la misma pulsación. */
  async enable(serverKey: string): Promise<void> {
    const permission = await Notification.requestPermission();
    this.permission.set(permission);
    if (permission !== 'granted') return;

    const subscription = await this.swPush.requestSubscription({ serverPublicKey: serverKey });
    await firstValueFrom(this.http.post(`${API_URL}/push-subscriptions`, subscription.toJSON()));
    this.endpoint.set(subscription.endpoint);
  }

  /** Al entrar con sesión: si este navegador ya tenía los avisos activados, que ahora le lleguen a esta cuenta. */
  sync(): void {
    if (!this.swPush.isEnabled) return;
    this.swPush.subscription.pipe(take(1)).subscribe((subscription) => {
      if (subscription) {
        this.http.post(`${API_URL}/push-subscriptions`, subscription.toJSON()).subscribe({ error: () => {} });
      }
    });
  }
}
