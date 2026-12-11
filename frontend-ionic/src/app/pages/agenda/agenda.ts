import { Component, OnInit, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { DatePipe } from '@angular/common';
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
  IonMenuButton,
  IonSelect,
  IonSelectOption,
  IonText,
  IonTitle,
  IonToolbar,
} from '@ionic/angular';
import { Appointments } from '../../services/appointments';
import { Customers } from '../../services/customers';
import { Services } from '../../services/services';
import { Users } from '../../services/users';
import { Customer } from '../../models/customer';
import { Service } from '../../models/service';
import {
  Appointment,
  AppointmentChanges,
  AppointmentStatus,
  StaffMember,
  appointmentStatusLabel,
} from '../../models/appointment';
import { dateRangeFor } from '../../core/date-range';
import { Push } from '../../core/push';

/** Mensaje de un 422 de Laravel, o uno genérico si fue otro error. */
function errorText(err: { error?: { errors?: Record<string, string[]> } }, fallback: string): string {
  return err.error?.errors ? Object.values(err.error.errors).flat().join(' ') : fallback;
}

@Component({
  selector: 'app-agenda',
  imports: [
    FormsModule,
    DatePipe,
    IonBadge,
    IonHeader,
    IonToolbar,
    IonButtons,
    IonMenuButton,
    IonTitle,
    IonContent,
    IonList,
    IonItem,
    IonInput,
    IonLabel,
    IonSelect,
    IonSelectOption,
    IonButton,
    IonText,
  ],
  templateUrl: './agenda.html',
  styleUrl: './agenda.scss',
})
export class Agenda implements OnInit {
  private api = inject(Appointments);
  private customersApi = inject(Customers);
  private servicesApi = inject(Services);
  private usersApi = inject(Users);

  protected readonly statusLabel = appointmentStatusLabel;
  protected readonly statuses = Object.keys(appointmentStatusLabel) as AppointmentStatus[];

  readonly date = signal(dateRangeFor('today').to!);
  readonly appointments = signal<Appointment[]>([]);
  readonly listError = signal<string | null>(null);

  readonly customers = signal<Customer[]>([]);
  readonly services = signal<Service[]>([]);
  readonly staff = signal<StaffMember[]>([]);

  // Nueva cita
  readonly customerId = signal<number | null>(null);
  readonly serviceId = signal<number | null>(null);
  readonly startsAt = signal('');
  readonly userId = signal<number | null>(null);
  readonly notes = signal('');
  readonly saving = signal(false);
  readonly formError = signal<string | null>(null);
  readonly savedHint = signal<string | null>(null);

  constructor() {
    // Fase 8: si llega un aviso con la APP abierta (cita nueva, recordatorio), la lista se pone al día.
    inject(Push).messages.pipe(takeUntilDestroyed()).subscribe(() => this.load());
  }

  ngOnInit(): void {
    this.load();
    this.customersApi.search().subscribe((list) => this.customers.set(list));
    this.servicesApi.list().subscribe((list) => this.services.set(list));
    this.usersApi.staff().subscribe((list) => this.staff.set(list));
  }

  onDateChange(date: string): void {
    if (!date) return; // el input queda vacío si se borra a mano
    this.date.set(date);
    this.listError.set(null);
    this.load();
  }

  create(): void {
    const customerId = this.customerId();
    const serviceId = this.serviceId();
    const startsAt = this.startsAt();
    if (!customerId || !serviceId || !startsAt) {
      this.formError.set('Elige el cliente, el servicio y la fecha y hora.');
      return;
    }

    this.saving.set(true);
    this.formError.set(null);
    this.savedHint.set(null);

    this.api
      .create({
        customer_id: customerId,
        service_id: serviceId,
        user_id: this.userId(),
        starts_at: startsAt,
        notes: this.notes().trim() || null,
      })
      .subscribe({
        next: (appointment) => {
          this.saving.set(false);
          const [day, time] = startsAt.split('T');
          this.savedHint.set(`✓ Cita de ${appointment.customer?.name} agendada: ${day} a las ${time}`);
          this.customerId.set(null);
          this.serviceId.set(null);
          this.startsAt.set('');
          this.userId.set(null);
          this.notes.set('');
          this.onDateChange(day); // la lista se va al día de la cita, para verla ahí
        },
        error: (err) => {
          this.saving.set(false);
          this.formError.set(errorText(err, 'No se pudo agendar la cita.'));
        },
      });
  }

  /** Asignar empleado o cambiar estatus. Se ve de inmediato; si el servidor lo rechaza, se regresa a lo guardado. */
  change(appointment: Appointment, changes: AppointmentChanges): void {
    this.listError.set(null);
    this.put({ ...appointment, ...changes });
    this.api.update(appointment.id, changes).subscribe({
      next: (updated) => this.put(updated),
      error: (err) => {
        this.put(appointment);
        this.listError.set(errorText(err, 'No se pudo guardar el cambio.'));
      },
    });
  }

  private put(appointment: Appointment): void {
    this.appointments.update((list) => list.map((a) => (a.id === appointment.id ? appointment : a)));
  }

  private load(): void {
    this.api.list(this.date()).subscribe((list) => this.appointments.set(list));
  }
}
