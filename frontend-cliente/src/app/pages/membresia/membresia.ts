import { Component, computed, inject, signal } from '@angular/core';
import { DatePipe, DecimalPipe } from '@angular/common';
import {
  IonBadge,
  IonContent,
  IonHeader,
  IonIcon,
  IonRefresher,
  IonRefresherContent,
  IonText,
  IonTitle,
  IonToolbar,
  RefresherCustomEvent,
  ViewWillEnter,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import { bagHandleOutline, calendarOutline } from 'ionicons/icons';
import { Session } from '../../core/session';
import { MembershipApi } from '../../services/membership';
import { MembershipSummary, membershipStatusColor, membershipStatusLabel } from '../../models/membership';

addIcons({ 'bag-handle-outline': bagHandleOutline, 'calendar-outline': calendarOutline });

/**
 * Mi membresía (requerimiento B3, CU-08): su plan, descuento y vigencia, sus
 * beneficios acumulados y su historial de visitas. Solo es de consulta: la
 * membresía la vende y la renueva la papelería.
 */
@Component({
  selector: 'app-membresia',
  imports: [
    DatePipe,
    DecimalPipe,
    IonHeader,
    IonToolbar,
    IonTitle,
    IonContent,
    IonRefresher,
    IonRefresherContent,
    IonBadge,
    IonIcon,
    IonText,
  ],
  templateUrl: './membresia.html',
  styleUrl: './membresia.scss',
})
export class Membresia implements ViewWillEnter {
  private api = inject(MembershipApi);
  protected session = inject(Session);

  protected readonly statusLabel = membershipStatusLabel;
  protected readonly statusColor = membershipStatusColor;

  readonly summary = signal<MembershipSummary | null>(null);
  readonly error = signal(false);

  /** La que se muestra en la tarjeta: la actual o, si todavía no empieza, la programada. */
  readonly shown = computed(() => this.summary()?.current ?? this.summary()?.next ?? null);
  /** Los planes, si no tiene membresía o ya se le venció (y no ha renovado). */
  readonly showPlans = computed(() => {
    const s = this.summary();
    return !!s && s.plans.length > 0 && !s.next && (!s.current || s.current.status === 'vencida');
  });

  ionViewWillEnter(): void {
    this.load();
  }

  refresh(event: RefresherCustomEvent): void {
    this.load(() => event.target.complete());
  }

  private load(done?: () => void): void {
    this.api.summary().subscribe({
      next: (summary) => {
        this.summary.set(summary);
        this.error.set(false);
        done?.();
      },
      error: () => {
        this.error.set(true);
        done?.();
      },
    });
  }
}
