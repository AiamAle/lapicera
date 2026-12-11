/** Un día del horario de atención — siempre son 7, de lunes a domingo. */
export interface OpeningDay {
  closed: boolean;
  /** "HH:MM", 24 horas */
  open: string;
  close: string;
}

/** Lo público de una papelería (GET /businesses, /businesses/{id}): con esto se pinta la APP. */
export interface Business {
  id: number;
  name: string;
  primary_color: string;
  /** Ruta relativa: se le antepone API_URL. null si no ha subido logo. */
  logo_url: string | null;
  address: string | null;
  phone: string | null;
  opening_hours: OpeningDay[] | null;
}

/** Horario de ese día de la semana, o null si el negocio no ha publicado su horario. */
export function hoursOn(business: Business, date: Date): OpeningDay | null {
  return business.opening_hours?.[(date.getDay() + 6) % 7] ?? null;
}
