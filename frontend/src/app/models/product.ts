import { Category } from './category';
import { API_URL } from '../core/config';

export type StockStatus = 'agotado' | 'bajo' | 'suficiente';

export interface Product {
  id: number;
  category_id: number;
  supplier_id: number | null;
  name: string;
  barcode: string | null;
  sku: string | null;
  purchase_price: string;
  sale_price: string;
  /** 0.16 (16%) o 0 (tasa 0%) — no todo se grava igual. */
  tax_rate: string;
  stock: number;
  min_stock: number;
  image_path: string | null;
  /** Ruta relativa (p.ej. "/products/5/photo") — usa productPhotoUrl() para el <img [src]>. Null si no tiene foto. */
  image_url: string | null;
  active: boolean;
  category?: Category;
}

/** URL completa lista para <img [src]>, o null si no tiene foto. */
export function productPhotoUrl(item: { image_url: string | null }): string | null {
  return item.image_url ? `${API_URL}${item.image_url}` : null;
}

/** Lo que se manda al crear/editar un producto (distinto de Product, que es la respuesta). */
export interface ProductPayload {
  name: string;
  barcode: string | null;
  sku: string | null;
  category_id: number;
  supplier_id: number | null;
  purchase_price: number;
  sale_price: number;
  tax_rate: number;
  stock: number;
  min_stock: number;
}

/** Forma reducida que devuelve GET /products/alerts (no es un Product completo). */
export interface ProductAlert {
  id: number;
  name: string;
  barcode: string | null;
  category: string;
  stock: number;
  min_stock: number;
  status: StockStatus;
  image_url: string | null;
}

/** Fila de GET /products/best-sellers. */
export interface BestSeller {
  id: number;
  name: string;
  total_quantity: number;
  total_revenue: string;
}

/**
 * Una fila del Excel de importación, ya parseada en el navegador — ver
 * parseProductImportFile() en productos.ts. `row` es el número de fila real
 * en el archivo (contando el encabezado), para que los errores que regresa
 * el backend señalen la misma fila que ve el dueño al abrir su Excel.
 */
export interface ProductImportRow {
  row: number;
  name: string;
  barcode: string | null;
  sku: string | null;
  category: string;
  supplier: string | null;
  purchase_price: number;
  sale_price: number;
  tax_rate: number | null;
  stock: number | null;
  min_stock: number | null;
}

export interface ProductImportResult {
  created: number;
  updated: number;
  errors: { row: number; message: string }[];
}
