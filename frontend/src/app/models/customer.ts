import { Membership } from './membership';

export interface Customer {
  id: number;
  customer_number: string;
  name: string;
  phone: string | null;
  enrolled_at: string;
  active: boolean;
  /** Ya entra a la APP del cliente (tiene contraseña). Lo manda la lista de Clientes. */
  has_app?: boolean;
}

export interface CustomerPayload {
  name: string;
  phone: string | null;
  /** Contraseña de la APP del cliente; si no va, se queda la que tenía. */
  password?: string;
}

/** Respuesta de GET /customers/{id}/balance — el saldo de cliente frecuente. */
export interface LoyaltyBalance {
  customer: Customer;
  /** Lo ganado en sus compras: en cada una, la mitad del descuento de su membresía. */
  accrued_total: number;
  redeemed_total: number;
  available: number;
  /** % de cada compra que gana hoy como saldo (0 sin membresía vigente). */
  earn_percent: number;
  /** Membresía vigente hoy (con su plan), o null. El Punto de Venta aplica su descuento. */
  membership: Membership | null;
}
