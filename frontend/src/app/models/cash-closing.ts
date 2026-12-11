export interface Expense {
  description: string;
  amount: number;
}

/**
 * Ventas del día por método de pago — vista previa antes de guardar el
 * corte. opening_amount es null si todavía nadie registró el fondo con el
 * que se abrió la caja ese día (ver services/cash-openings.ts) — sin eso
 * no se puede cerrar la caja.
 */
export interface CashClosingSummary {
  date: string;
  opening_amount: number | null;
  cash_sales: number;
  card_sales: number;
  transfer_sales: number;
  /** El corte ya guardado de ese día, si alguien ya cerró la caja (una sola caja física, cualquiera que la haya cerrado). */
  closing: CashClosing | null;
}

export interface CashClosing {
  id: number;
  date: string;
  opening_amount: string;
  cash_sales: string;
  card_sales: string;
  transfer_sales: string;
  expenses: Expense[];
  expenses_total: string;
  expected_cash: string;
  final_count: string;
  difference: string;
  created_at: string;
  creator?: { id: number; name: string };
}

/**
 * Lo que se manda al cerrar caja — el desglose de ventas y el fondo
 * inicial los calcula el servidor (el fondo inicial sale del CashOpening
 * del día, ya no se vuelve a pedir aquí).
 */
export interface CashClosingPayload {
  date: string;
  expenses: Expense[];
  final_count: number;
}
