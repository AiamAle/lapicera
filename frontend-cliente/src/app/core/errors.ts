import { HttpErrorResponse } from '@angular/common/http';

/** Texto para el cliente: los mensajes de un 422 de Laravel, o uno según el error. */
export function errorText(err: HttpErrorResponse, fallback: string): string {
  if (err.status === 422 && err.error?.errors) return Object.values<string[]>(err.error.errors).flat().join(' ');
  if (err.status === 429) return 'Demasiados intentos. Espera un minuto y vuelve a intentar.';
  if (err.status === 0) return 'No hay conexión con la papelería. Revisa tu internet.';
  return fallback;
}
