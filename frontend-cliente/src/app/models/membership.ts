export type MembershipStatus = 'programada' | 'activa' | 'por_vencer' | 'vencida';

export const membershipStatusLabel: Record<MembershipStatus, string> = {
  programada: 'Programada',
  activa: 'Activa',
  por_vencer: 'Por vencer',
  vencida: 'Vencida',
};

export const membershipStatusColor: Record<MembershipStatus, string> = {
  programada: 'medium',
  activa: 'success',
  por_vencer: 'warning',
  vencida: 'danger',
};

/** Plan de la papelería (ej. «Plan Escolar»). */
export interface MembershipPlan {
  id: number;
  name: string;
  price: string;
  duration_days: number;
  discount_percent: string;
}

/** Un periodo de membresía: starts_on/ends_on son "YYYY-MM-DD". */
export interface Membership {
  id: number;
  starts_on: string;
  ends_on: string;
  status: MembershipStatus;
  /** Días que le quedan contando hoy. */
  days_left: number;
  plan?: Pick<MembershipPlan, 'id' | 'name' | 'discount_percent'>;
}

/** Saldo de cliente frecuente: con membresía, cada compra gana al instante la mitad de su descuento. */
export interface Loyalty {
  available: number;
  accrued_total: number;
  redeemed_total: number;
  /** % de cada compra que gana hoy (0 sin membresía vigente). */
  earn_percent: number;
}

/** Una compra en el mostrador o una cita atendida. */
export interface Visit {
  type: 'compra' | 'cita';
  /** ISO-8601 (UTC) */
  at: string;
  /** Folio de la compra o nombre del servicio. */
  title: string | null;
  total: string | null;
}

/** GET /client/membership */
export interface MembershipSummary {
  current: Membership | null;
  next: Membership | null;
  plans: MembershipPlan[];
  loyalty: Loyalty;
  savings_total: number;
  visits_count: number;
  visits: Visit[];
}
