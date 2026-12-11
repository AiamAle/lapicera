/** Promoción que el negocio manda a sus clientes (fase 6): notificación push y aviso en el Inicio de su APP. */
export interface Promotion {
  id: number;
  title: string;
  body: string;
  /** A cuántos celulares llegó al mandarla. */
  sent_count: number;
  created_at: string;
}

export interface PromotionPayload {
  title: string;
  body: string;
}

/** GET /promotions: las últimas y a cuántos celulares llegaría una nueva. */
export interface PromotionsOverview {
  subscribers: number;
  promotions: Promotion[];
}
