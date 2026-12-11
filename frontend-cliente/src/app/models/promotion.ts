/** Promoción de la papelería (GET /client/promotions). created_at llega en ISO-8601 (UTC). */
export interface Promotion {
  id: number;
  title: string;
  body: string;
  created_at: string;
}
