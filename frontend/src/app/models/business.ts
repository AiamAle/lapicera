/** Un día en "Horarios de atención" — siempre son 7, de lunes a domingo. */
export interface OpeningDay {
  closed: boolean;
  /** "HH:MM", 24 horas */
  open: string;
  close: string;
}

/** El negocio de quien inició sesión: su marca y los datos que salen en el ticket. */
export interface Business {
  id: number;
  name: string;
  primary_color: string;
  address: string | null;
  phone: string | null;
  rfc: string | null;
  opening_hours: OpeningDay[] | null;
  /** Ruta relativa: se le antepone API_URL. null si no ha subido logo. */
  logo_url: string | null;
  /** Hasta qué día tiene pagada su mensualidad (fase 7); null = sin vencimiento. */
  paid_until?: string | null;
}

export type BusinessPayload = Pick<Business, 'name' | 'primary_color' | 'address' | 'phone' | 'rfc' | 'opening_hours'>;
