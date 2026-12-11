import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe, DecimalPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { takeUntilDestroyed, toObservable } from '@angular/core/rxjs-interop';
import { Router } from '@angular/router';
import {
  IonButton,
  IonContent,
  IonFooter,
  IonHeader,
  IonItem,
  IonSpinner,
  IonText,
  IonTextarea,
  IonTitle,
  IonToolbar,
  ToastController,
  ViewWillEnter,
} from '@ionic/angular';
import { catchError, of, switchMap } from 'rxjs';
import { errorText } from '../../core/errors';
import { Session } from '../../core/session';
import { Appointments } from '../../services/appointments';
import { hoursOn } from '../../models/business';
import { Service, StaffMember } from '../../models/appointment';

const WEEKDAYS = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
/** Cuántos días hacia adelante se puede apartar. */
const DAYS_AHEAD = 14;

interface DayOption {
  /** "YYYY-MM-DD" */
  value: string;
  top: string;
  day: number;
  closed: boolean;
}

/** "YYYY-MM-DD" en hora local; nunca toISOString(), que en la noche ya da el día siguiente (ver date-range.ts de frontend-ionic). */
function localDate(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/**
 * Agendar (requerimiento B2, CU-07): servicio, quién atiende o «Cualquiera»,
 * día y un horario libre. Los horarios los calcula la nube con el horario del
 * negocio, la duración del servicio y las citas ya apartadas.
 */
@Component({
  selector: 'app-agendar',
  imports: [
    DatePipe,
    DecimalPipe,
    FormsModule,
    IonHeader,
    IonToolbar,
    IonTitle,
    IonContent,
    IonItem,
    IonTextarea,
    IonSpinner,
    IonText,
    IonFooter,
    IonButton,
  ],
  templateUrl: './agendar.html',
  styleUrl: './agendar.scss',
})
export class Agendar implements OnInit, ViewWillEnter {
  private api = inject(Appointments);
  private session = inject(Session);
  private router = inject(Router);
  private toastCtrl = inject(ToastController);

  readonly services = signal<Service[]>([]);
  readonly staff = signal<StaffMember[]>([]);
  readonly loaded = signal(false);

  readonly serviceId = signal<number | null>(null);
  /** null es «Cualquiera». */
  readonly userId = signal<number | null>(null);
  readonly date = signal<string | null>(null);
  readonly time = signal<string | null>(null);
  readonly notes = signal('');

  readonly slots = signal<string[]>([]);
  readonly loadingSlots = signal(false);
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);
  /** Para volver a pedir los horarios sin cambiar nada: al regresar a la pestaña o si alguien más ganó el horario. */
  private readonly reload = signal(0);

  readonly noSchedule = computed(() => !this.session.business()?.opening_hours);
  readonly selectedService = computed(() => this.services().find((s) => s.id === this.serviceId()) ?? null);
  readonly days = computed<DayOption[]>(() => {
    const business = this.session.business();
    const today = new Date();
    return Array.from({ length: DAYS_AHEAD }, (_, i) => {
      const d = new Date(today.getFullYear(), today.getMonth(), today.getDate() + i);
      const hours = business ? hoursOn(business, d) : null;
      return {
        value: localDate(d),
        top: i === 0 ? 'Hoy' : i === 1 ? 'Mañana' : WEEKDAYS[d.getDay()],
        day: d.getDate(),
        closed: !hours || hours.closed,
      };
    });
  });

  private readonly query = computed(() => {
    this.reload();
    const serviceId = this.serviceId();
    const date = this.date();
    return serviceId && date ? { serviceId, date, userId: this.userId() } : null;
  });

  constructor() {
    // Cada cambio de servicio, persona o día pide los horarios de nuevo; switchMap descarta respuestas viejas.
    toObservable(this.query)
      .pipe(
        switchMap((query) => {
          this.time.set(null);
          if (!query) return of([]);
          this.loadingSlots.set(true);
          return this.api.slots(query.serviceId, query.date, query.userId).pipe(
            catchError(() => {
              this.error.set('No se pudieron cargar los horarios. Revisa tu internet.');
              return of([]);
            }),
          );
        }),
        takeUntilDestroyed(),
      )
      .subscribe((slots) => {
        this.loadingSlots.set(false);
        this.slots.set(slots);
      });
  }

  ngOnInit(): void {
    this.date.set(this.days().find((d) => !d.closed)?.value ?? null);
    this.api.services().subscribe({
      next: (list) => {
        this.services.set(list);
        this.loaded.set(true);
        if (list.length === 1) this.serviceId.set(list[0].id);
      },
      error: () => {
        this.loaded.set(true);
        this.error.set('No se pudieron cargar los servicios. Revisa tu internet.');
      },
    });
    this.api.staff().subscribe((list) => this.staff.set(list));
  }

  ionViewWillEnter(): void {
    this.reload.update((n) => n + 1);
  }

  pickService(id: number): void {
    this.serviceId.set(id);
    this.error.set(null);
  }

  pickStaff(id: number | null): void {
    this.userId.set(id);
    this.error.set(null);
  }

  pickDay(day: DayOption): void {
    if (day.closed) return;
    this.date.set(day.value);
    this.error.set(null);
  }

  book(): void {
    const serviceId = this.serviceId();
    const date = this.date();
    const time = this.time();
    if (!serviceId || !date || !time || this.saving()) return;

    this.saving.set(true);
    this.error.set(null);
    this.api
      .book({ service_id: serviceId, user_id: this.userId(), date, time, notes: this.notes().trim() || null })
      .subscribe({
        next: () => {
          this.saving.set(false);
          this.notes.set('');
          this.reload.update((n) => n + 1);
          this.confirmed();
        },
        error: (err) => {
          this.saving.set(false);
          this.error.set(errorText(err, 'No se pudo apartar la cita. Intenta de nuevo.'));
          // CU-07: si alguien más apartó ese horario mientras elegía, se muestran los horarios al día.
          if (err.status === 422) this.reload.update((n) => n + 1);
        },
      });
  }

  private async confirmed(): Promise<void> {
    const toast = await this.toastCtrl.create({
      message: 'Tu cita quedó apartada. La papelería te la confirmará.',
      duration: 3500,
      color: 'success',
      position: 'top',
    });
    await toast.present();
    this.router.navigateByUrl('/inicio');
  }
}
