/**
 * Pinta la APP con el color del negocio: Ionic toma todo su color "primary"
 * de estas variables, y la barra del celular (PWA) de theme-color. Sin
 * negocio (catálogo) regresa al azul de Lapicera. Copia de frontend-ionic.
 */
export function applyBrand(color: string | null | undefined): void {
  const style = document.documentElement.style;
  const meta = document.querySelector('meta[name="theme-color"]');

  if (!color) {
    for (const suffix of ['', '-rgb', '-shade', '-tint']) style.removeProperty(`--ion-color-primary${suffix}`);
    meta?.setAttribute('content', '#2563eb');
    return;
  }

  const rgb = [1, 3, 5].map((i) => parseInt(color.slice(i, i + 2), 16));
  const hex = (values: number[]) => '#' + values.map((v) => Math.round(v).toString(16).padStart(2, '0')).join('');

  style.setProperty('--ion-color-primary', color);
  style.setProperty('--ion-color-primary-rgb', rgb.join(', '));
  // Mismas proporciones que el generador de colores de Ionic: shade 12% más oscuro, tint 10% más claro.
  style.setProperty('--ion-color-primary-shade', hex(rgb.map((v) => v * 0.88)));
  style.setProperty('--ion-color-primary-tint', hex(rgb.map((v) => v + (255 - v) * 0.1)));
  meta?.setAttribute('content', color);
}
