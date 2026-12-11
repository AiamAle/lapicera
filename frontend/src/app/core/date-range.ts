export type DateRangePeriod = 'today' | 'week' | 'month' | 'all';

/**
 * Convierte un periodo (hoy/semana/mes/todo) en un rango from/to
 * (YYYY-MM-DD) para los filtros del backend. "Semana" y "mes" son ventanas
 * de los últimos 7/30 días, no mes calendario — mismo criterio que ya usa
 * Reportes ("últimos 30 días"). Lo usan tanto Top Vendedores como el
 * exportador de Ventas para no repetir este cálculo dos veces.
 *
 * `fmt` arma la fecha con getFullYear/getMonth/getDate (hora LOCAL del
 * navegador) — a propósito, NUNCA toISOString(), que convierte a UTC: en
 * México (UTC-6), entre las 6pm y la medianoche toISOString() ya reporta
 * el día siguiente, y esa fecha adelantada se colaba tal cual al nombre
 * del CSV exportado y al rango que le pedía al backend.
 */
export function dateRangeFor(period: DateRangePeriod): { from?: string; to?: string } {
  const fmt = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  const today = new Date();
  const to = fmt(today);

  switch (period) {
    case 'today':
      return { from: to, to };
    case 'week': {
      const from = new Date(today);
      from.setDate(from.getDate() - 6);
      return { from: fmt(from), to };
    }
    case 'month': {
      const from = new Date(today);
      from.setDate(from.getDate() - 29);
      return { from: fmt(from), to };
    }
    case 'all':
    default:
      return {};
  }
}
