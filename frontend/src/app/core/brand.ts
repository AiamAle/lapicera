/**
 * Pinta la app con el color del negocio: los estilos usan
 * var(--brand, #2563eb). Sin negocio (login, sesión cerrada) regresa al
 * azul de Lapicera.
 */
export function applyBrand(color: string | null | undefined): void {
  if (color) document.documentElement.style.setProperty('--brand', color);
  else document.documentElement.style.removeProperty('--brand');
}

/** Contraste (WCAG) del texto blanco sobre el color: abajo de 3 los botones y el menú no se leen. */
export function contrastWithWhite(hex: string): number {
  const [r, g, b] = [1, 3, 5].map((i) => {
    const c = parseInt(hex.slice(i, i + 2), 16) / 255;
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  });
  return 1.05 / (0.2126 * r + 0.7152 * g + 0.0722 * b + 0.05);
}
