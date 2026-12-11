export interface HeldSaleItemPayload {
  product_id: number;
  quantity: number;
}

export interface HeldSalePayload {
  reference_name: string;
  note?: string | null;
  items: HeldSaleItemPayload[];
}

/** Línea enriquecida que devuelve el backend (con nombre/precio actual). */
export interface HeldSaleItem {
  product_id: number;
  quantity: number;
  name: string;
  unit_price: number;
}

export interface HeldSale {
  id: number;
  reference_name: string;
  note: string | null;
  items: HeldSaleItem[];
  total_estimate: number;
  created_by: string | null;
  created_at: string;
}
