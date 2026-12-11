export type AppointmentStatus = 'pendiente' | 'confirmada' | 'atendida' | 'cancelada';

export const appointmentStatusLabel: Record<AppointmentStatus, string> = {
  pendiente: 'Por confirmar',
  confirmada: 'Confirmada',
  atendida: 'Atendida',
  cancelada: 'Cancelada',
};

/** Color de Ionic del badge de cada estado. */
export const appointmentStatusColor: Record<AppointmentStatus, string> = {
  pendiente: 'warning',
  confirmada: 'success',
  atendida: 'medium',
  cancelada: 'danger',
};

/** Servicio que se puede agendar (GET /client/services). */
export interface Service {
  id: number;
  name: string;
  price: string;
  duration_minutes: number;
}

/** Quien atiende (GET /client/staff). */
export interface StaffMember {
  id: number;
  name: string;
}

/** Cita del cliente. starts_at/ends_at llegan en ISO-8601 (UTC): mostrarlas con DatePipe. */
export interface Appointment {
  id: number;
  starts_at: string;
  ends_at: string;
  status: AppointmentStatus;
  notes: string | null;
  service?: Pick<Service, 'id' | 'name' | 'price' | 'duration_minutes'>;
  staff?: StaffMember | null;
}

/** date "YYYY-MM-DD" y time "HH:MM" tal cual vienen de la lista de horarios libres; sin user_id es «Cualquiera». */
export interface BookingPayload {
  service_id: number;
  user_id: number | null;
  date: string;
  time: string;
  notes: string | null;
}
