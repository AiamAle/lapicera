import { Component, computed, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import {
  IonBadge,
  IonButton,
  IonButtons,
  IonContent,
  IonHeader,
  IonIcon,
  IonRefresher,
  IonRefresherContent,
  IonText,
  IonToolbar,
  RefresherCustomEvent,
  ViewWillEnter,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import {
  callOutline,
  checkmarkCircleOutline,
  downloadOutline,
  locationOutline,
  logOutOutline,
  megaphoneOutline,
  notificationsOutline,
  timeOutline,
} from 'ionicons/icons';
import { API_URL } from '../../core/config';
import { Install } from '../../core/install';
import { Push } from '../../core/push';
import { Session } from '../../core/session';
import { Appointments } from '../../services/appointments';
import { Promotions } from '../../services/promotions';
import { hoursOn } from '../../models/business';
import { Appointment, appointmentStatusColor, appointmentStatusLabel } from '../../models/appointment';
import { Promotion } from '../../models/promotion';

addIcons({
  'call-outline': callOutline,
  'checkmark-circle-outline': checkmarkCircleOutline,
  'download-outline': downloadOutline,
  'location-outline': locationOutline,
  'log-out-outline': logOutOutline,
  'megaphone-outline': megaphoneOutline,
  'notifications-outline': notificationsOutline,
  'time-outline': timeOutline,
});

/** Inicio: sus próximas citas con su estado, las promociones, activar avisos, instalar la APP y los datos de su papelería. */
@Component({
  selector: 'app-inicio',
  imports: [
    DatePipe,
    RouterLink,
    IonHeader,
    IonToolbar,
    IonButtons,
    IonButton,
    IonIcon,
    IonContent,
    IonRefresher,
    IonRefresherContent,
    IonBadge,
    IonText,
  ],
  templateUrl: './inicio.html',
  styleUrl: './inicio.scss',
})
export class Inicio implements ViewWillEnter {
  private api = inject(Appointments);
  private promotionsApi = inject(Promotions);
  protected session = inject(Session);
  protected install = inject(Install);
  protected push = inject(Push);

  protected readonly apiUrl = API_URL;
  protected readonly statusLabel = appointmentStatusLabel;
  protected readonly statusColor = appointmentStatusColor;

  readonly appointments = signal<Appointment[]>([]);
  readonly promotions = signal<Promotion[]>([]);
  readonly loaded = signal(false);
  readonly error = signal(false);
  readonly enablingPush = signal(false);
  readonly pushError = signal<string | null>(null);

  readonly firstName = computed(() => this.session.profile()?.name.split(' ')[0] ?? '');
  readonly todayHours = computed(() => {
    const business = this.session.business();
    return business ? hoursOn(business, new Date()) : null;
  });

  constructor() {
    // Si llega un aviso con la APP abierta (cita confirmada, promoción…), se ve de una vez.
    this.push.messages.pipe(takeUntilDestroyed()).subscribe(() => this.load());
  }

  /** Cada vez que se abre la pestaña: el negocio pudo confirmar una cita mientras tanto. */
  ionViewWillEnter(): void {
    this.load();
  }

  /** Directo del botón: en iPhone el permiso solo se puede pedir en la misma pulsación. */
  async enablePush(key: string): Promise<void> {
    this.enablingPush.set(true);
    this.pushError.set(null);
    try {
      await this.push.enable(key);
    } catch {
      this.pushError.set('No se pudieron activar las notificaciones. Revisa tu internet e intenta de nuevo.');
    } finally {
      this.enablingPush.set(false);
    }
  }

  refresh(event: RefresherCustomEvent): void {
    this.load(() => event.target.complete());
  }

  private load(done?: () => void): void {
    this.promotionsApi.recent().subscribe({ next: (list) => this.promotions.set(list), error: () => {} });
    this.api.mine().subscribe({
      next: (list) => {
        this.appointments.set(list);
        this.error.set(false);
        this.loaded.set(true);
        done?.();
      },
      error: () => {
        this.error.set(true);
        this.loaded.set(true);
        done?.();
      },
    });
  }
}
