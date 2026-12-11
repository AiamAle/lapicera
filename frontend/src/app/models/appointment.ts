import { Worker } from './user';

export type AppointmentStatus = 'pendiente' | 'confirmada' | 'atendida' | 'cancelada';

export const appointmentStatusLabel: Record<AppointmentStatus, string> = {
  pendiente: 'Pendiente',
  confirmada: 'Confirmada',
  atendida: 'Atendida',
  cancelada: 'Cancelada',
};

/** Empleado al que se le puede asignar una cita (GET /staff). */
export type StaffMember = Pick<Worker, 'id' | 'name'>;

/** Cita de un cliente para un servicio. starts_at/ends_at llegan en ISO-8601 (UTC): mostrarlas con DatePipe. */
export interface Appointment {
  id: number;
  customer_id: number;
  service_id: number;
  user_id: number | null;
  starts_at: string;
  ends_at: string;
  status: AppointmentStatus;
  notes: string | null;
  /** Quién la agendó en el mostrador; null si la apartó el cliente desde su APP. */
  created_by: number | null;
  customer?: { id: number; name: string; customer_number: string };
  service?: { id: number; name: string; duration_minutes: number };
  staff?: StaffMember | null;
}

/** starts_at va en hora local, tal cual sale del input datetime-local ("2026-11-25T10:00"); la duración la pone el servicio. */
export interface AppointmentPayload {
  customer_id: number;
  service_id: number;
  user_id: number | null;
  starts_at: string;
  notes: string | null;
}

/** Lo que se puede cambiar de una cita ya agendada. */
export type AppointmentChanges = Partial<Pick<Appointment, 'user_id' | 'status'>>;

/** Para avisar en pantalla de una cita que apartó un cliente (fase 8): "Ana · Engargolado · mié, 10 dic, 10:00". */
export function appointmentSummary(a: Appointment): string {
  const when = new Date(a.starts_at).toLocaleString('es-MX', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  });
  return [a.customer?.name, a.service?.name, when].filter(Boolean).join(' · ');
}
