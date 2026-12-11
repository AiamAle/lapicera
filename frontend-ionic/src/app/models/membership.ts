import { PaymentMethod } from './sale';

/** Plan de membresía del negocio (ej. «Plan Escolar»). */
export interface MembershipPlan {
  id: number;
  name: string;
  price: string;
  duration_days: number;
  discount_percent: string;
  active: boolean;
}

export interface MembershipPlanPayload {
  name: string;
  price: number;
  duration_days: number;
  discount_percent: number;
}

export type MembershipStatus = 'programada' | 'activa' | 'por_vencer' | 'vencida';

export const membershipStatusLabel: Record<MembershipStatus, string> = {
  programada: 'Programada',
  activa: 'Activa',
  por_vencer: 'Por vencer',
  vencida: 'Vencida',
};

/** Un periodo de membresía de un cliente (renovar crea otro periodo). */
export interface Membership {
  id: number;
  customer_id: number;
  membership_plan_id: number;
  starts_on: string;
  ends_on: string;
  price_paid: string;
  payment_method: PaymentMethod;
  status: MembershipStatus;
  /** Días que le quedan contando hoy. */
  days_left: number;
  customer?: { id: number; name: string; customer_number: string };
  plan?: Pick<MembershipPlan, 'id' | 'name' | 'discount_percent'>;
}

export interface MembershipPayload {
  customer_id: number;
  membership_plan_id: number;
  payment_method: PaymentMethod;
}
