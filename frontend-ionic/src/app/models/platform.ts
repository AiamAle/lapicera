/** Un negocio en el panel del administrador de Lapicera (fase 7). */
export interface PlatformBusiness {
  id: number;
  name: string;
  created_at: string;
  /** "YYYY-MM-DD"; null = sin vencimiento (negocios de antes de la fase 7). */
  paid_until: string | null;
  active: boolean;
  /** Su primer administrador. */
  owner: { name: string; username: string } | null;
}

/** Un cobro: el ID para registrar un negocio nuevo, o una renovación (nace ya usada). */
export interface SubscriptionCode {
  id: number;
  code: string;
  months: number;
  amount: string;
  note: string | null;
  business_id: number | null;
  used_at: string | null;
  created_at: string;
  business?: { id: number; name: string } | null;
}

/** GET /platform/overview */
export interface PlatformOverview {
  monthly_price: number;
  income_this_month: number;
  businesses: PlatformBusiness[];
  codes: SubscriptionCode[];
}
