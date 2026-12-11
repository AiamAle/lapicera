export type PaymentMethod = 'efectivo' | 'tarjeta' | 'transferencia';
export type SaleStatus = 'completada' | 'cancelada';

export interface SaleItem {
  id: number;
  sale_id: number;
  product_id: number;
  product_name: string;
  quantity: number;
  unit_price: string;
  subtotal: string;
  /** Tasa del producto al momento de vender (0.16 o 0) — copiada, no cambia si el producto cambia después. */
  tax_rate: string;
  /** Porción de IVA ya incluida en "subtotal" (no se cobra aparte). */
  tax_amount: string;
  /** Descuento por producto (0-100%) elegido en el carrito antes de cobrar. */
  discount_percent: string;
  /** Monto de ese descuento, ya calculado sobre "subtotal". */
  discount_amount: string;
}

export interface Sale {
  id: number;
  folio: string;
  user_id: number;
  customer_id: number | null;
  subtotal: string;
  tax_total: string;
  discount_total: string;
  /**
   * Suma de los descuentos por producto (barra de 0-100% en el carrito) —
   * aparte de discount_total, que es el de promoción de cliente frecuente.
   * El nombre de la columna quedó de cuando esto era un descuento fijo por
   * mayoreo (5%/12%); se conserva para no tocar el esquema de la base de
   * datos ni las ventas ya registradas.
   */
  wholesale_discount_total: string;
  total: string;
  payment_method: PaymentMethod;
  amount_received: string | null;
  change_given: string | null;
  status: SaleStatus;
  cancelled_at: string | null;
  cancel_reason: string | null;
  created_at: string;
  items?: SaleItem[];
  user?: { id: number; name: string };
  customer?: { id: number; name: string; customer_number: string } | null;
}

/** Línea del carrito en el frontend, antes de cobrar. */
export interface CartLine {
  productId: number;
  name: string;
  unitPrice: number;
  quantity: number;
  stock: number;
  /** Copiada del producto — el precio ya la incluye, se usa solo para la vista previa de IVA. */
  taxRate: number;
  /** A pedido: descuento de 0-100% elegido con la barra deslizable de esta línea. */
  discountPercent: number;
}
