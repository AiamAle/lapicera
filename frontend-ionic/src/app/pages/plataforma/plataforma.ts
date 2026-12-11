import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe, DecimalPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import {
  IonBadge,
  IonButton,
  IonButtons,
  IonContent,
  IonHeader,
  IonInput,
  IonItem,
  IonLabel,
  IonList,
  IonNote,
  IonText,
  IonTitle,
  IonToolbar,
} from '@ionic/angular';
import { Auth } from '../../core/auth';
import { PlatformApi } from '../../services/platform';
import { PlatformBusiness, PlatformOverview, SubscriptionCode } from '../../models/platform';

/**
 * Fase 7: panel del administrador de Lapicera. Cuando un tendero le paga su
 * mensualidad, genera el ID con el que registra su negocio; ve el vencimiento
 * de cada negocio y lo renueva cuando le vuelven a pagar.
 */
@Component({
  selector: 'app-plataforma',
  imports: [
    FormsModule,
    DatePipe,
    DecimalPipe,
    IonHeader,
    IonToolbar,
    IonTitle,
    IonButtons,
    IonButton,
    IonContent,
    IonList,
    IonItem,
    IonLabel,
    IonInput,
    IonBadge,
    IonNote,
    IonText,
  ],
  templateUrl: './plataforma.html',
  styleUrl: './plataforma.scss',
})
export class Plataforma implements OnInit {
  protected auth = inject(Auth);
  private api = inject(PlatformApi);

  readonly overview = signal<PlatformOverview | null>(null);
  readonly months = signal(1);
  readonly note = signal('');
  readonly issuing = signal(false);
  readonly issued = signal<SubscriptionCode | null>(null);
  readonly copied = signal(false);
  readonly error = signal<string | null>(null);

  /** Color del ion-badge según el estado del negocio. */
  readonly badgeColor = { ok: 'success', warn: 'warning', bad: 'danger', none: 'medium' } as const;

  readonly price = computed(() => this.overview()?.monthly_price ?? 0);
  readonly activeCount = computed(() => this.overview()?.businesses.filter((b) => b.active).length ?? 0);
  readonly expiredCount = computed(() => this.overview()?.businesses.filter((b) => !b.active).length ?? 0);

  ngOnInit(): void {
    this.load();
  }

  /** Un tendero pagó: su ID para registrar el negocio en «¿Negocio nuevo?». */
  issue(): void {
    const months = Number(this.months());
    if (!Number.isInteger(months) || months < 1 || months > 12) {
      this.error.set('Los meses pagados van de 1 a 12.');
      return;
    }

    this.issuing.set(true);
    this.error.set(null);
    this.copied.set(false);
    this.api.issue(months, this.note().trim() || null).subscribe({
      next: (code) => {
        this.issuing.set(false);
        this.issued.set(code);
        this.months.set(1);
        this.note.set('');
        this.load();
      },
      error: (err) => {
        this.issuing.set(false);
        this.error.set(errorText(err, 'No se pudo generar el ID.'));
      },
    });
  }

  copy(code: string): void {
    // Sin HTTPS no hay portapapeles: el ID se ve grande para copiarlo a mano.
    navigator.clipboard?.writeText(code).then(
      () => {
        this.copied.set(true);
        setTimeout(() => this.copied.set(false), 2000);
      },
      () => {},
    );
  }

  /** El negocio volvió a pagar: un mes más, y el cobro queda en el historial. */
  renew(business: PlatformBusiness): void {
    if (!confirm(`¿${business.name} ya te pagó? Se le suma 1 mes y queda registrado el cobro de $${this.price()}.`)) return;

    this.error.set(null);
    this.api.renew(business.id, 1).subscribe({
      next: (overview) => this.overview.set(overview),
      error: (err) => this.error.set(errorText(err, 'No se pudo renovar.')),
    });
  }

  /** Un ID que nadie ha usado (por ejemplo, generado por error). */
  cancel(code: SubscriptionCode): void {
    if (!confirm(`¿Cancelar el ID ${code.code}? Ya no servirá para registrar un negocio.`)) return;

    this.error.set(null);
    this.api.cancel(code.id).subscribe({
      next: () => this.load(),
      error: (err) => this.error.set(errorText(err, 'No se pudo cancelar el ID.')),
    });
  }

  status(business: PlatformBusiness): { label: string; tone: 'ok' | 'warn' | 'bad' | 'none' } {
    if (!business.paid_until) return { label: 'Sin vencimiento', tone: 'none' };
    if (!business.active) return { label: 'Vencido', tone: 'bad' };
    return daysUntil(business.paid_until) <= 5 ? { label: 'Vence pronto', tone: 'warn' } : { label: 'Al corriente', tone: 'ok' };
  }

  private load(): void {
    this.api.overview().subscribe({
      next: (overview) => this.overview.set(overview),
      error: (err) => this.error.set(errorText(err, 'No se pudo cargar el panel.')),
    });
  }
}

/** Días que faltan para "YYYY-MM-DD" (en hora local). */
function daysUntil(date: string): number {
  const [y, m, d] = date.split('-').map(Number);
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  return Math.round((new Date(y, m - 1, d).getTime() - today.getTime()) / 86_400_000);
}

/** Mensaje de un 422 de Laravel, o uno genérico si fue otro error. */
function errorText(err: { error?: { errors?: Record<string, string[]> } }, fallback: string): string {
  return err.error?.errors ? Object.values(err.error.errors).flat().join(' ') : fallback;
}
