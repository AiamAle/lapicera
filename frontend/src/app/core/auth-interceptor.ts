import { HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { Auth } from './auth';

/**
 * Agrega "Authorization: Bearer {token}" a cada request. Si el backend
 * responde 401 (token inválido/expirado), cierra la sesión local y manda
 * a /login en vez de dejar que cada componente maneje ese caso por su cuenta.
 */
export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const auth = inject(Auth);
  const router = inject(Router);
  const token = auth.token;

  // ngrok gratis contesta con su página de aviso, en vez de la API, si no llega este encabezado.
  const headers: Record<string, string> = req.url.includes('.ngrok') ? { 'ngrok-skip-browser-warning': '1' } : {};
  if (token) headers['Authorization'] = `Bearer ${token}`;
  const authedReq = req.clone({ setHeaders: headers });

  return next(authedReq).pipe(
    catchError((err) => {
      if (err.status === 401) {
        auth.logout();
        router.navigateByUrl('/login');
      }
      // Fase 7: la mensualidad del negocio venció; nada funciona hasta que el administrador la renueve.
      if (err.status === 402) {
        auth.subscriptionNotice.set(err.error?.message ?? null);
        router.navigateByUrl('/suscripcion');
      }
      return throwError(() => err);
    }),
  );
};
