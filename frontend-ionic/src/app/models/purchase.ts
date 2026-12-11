export interface PurchaseItemPayload {
  product_id: number;
  quantity: number;
  unit_cost: number;
  /** Conceptos estilo CFDI (a pedido, ver imagen de factura del dueño). */
  clave_sat?: string | null;
  identificacion?: string | null;
  clave_unidad?: string | null;
  unidad?: string | null;
  discount?: number;
  is_tax_object?: boolean;
}

export interface PurchasePayload {
  supplier_id: number;
  purchase_date: string;
  notes?: string | null;
  items: PurchaseItemPayload[];
}

export interface PurchaseItem {
  id: number;
  product_id: number;
  product_name: string;
  tax_rate: string;
  quantity: number;
  unit_cost: string;
  subtotal: string;
  clave_sat: string | null;
  identificacion: string | null;
  clave_unidad: string | null;
  unidad: string | null;
  discount: string;
  is_tax_object: boolean;
  tax_amount: string;
}

export interface Purchase {
  id: number;
  /** Null si el proveedor original ya se borró (la compra se conserva, solo se desliga). */
  supplier_id: number | null;
  purchase_date: string;
  notes: string | null;
  subtotal_16: string;
  subtotal_0: string;
  total: string;
  supplier?: { id: number; name: string } | null;
  items?: PurchaseItem[];
  created_at: string;
}

/**
 * Fila del reporte mensual/anual por proveedor (GET /purchases/report).
 * Los tres montos vienen del cast `decimal:2` de Eloquent, que SIEMPRE
 * serializa como string (igual que subtotal_16/subtotal_0/total en
 * `Purchase` arriba) — nunca son un `number` de verdad en tiempo de
 * ejecución, aunque vengan de una suma (SUM()) en vez de una columna.
 */
export interface SupplierPurchaseReport {
  supplier_id: number;
  supplier_name: string;
  subtotal_16: string;
  subtotal_0: string;
  total: string;
}
