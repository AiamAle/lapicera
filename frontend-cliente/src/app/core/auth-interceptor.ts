import { HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { Session } from './session';

/**
 * Agrega "Authorization: Bearer {token}" a cada request. Si el backend
 * responde 401 (token vencido o revocado) o 402 (la papelería no pagó su
 * suscripción a Lapicera), olvida la sesión y regresa a la pantalla de entrar
 * de su papelería, que en el 402 dice que no está disponible.
 */
export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const session = inject(Session);
  const router = inject(Router);
  const token = session.token;

  // ngrok gratis contesta con su página de aviso, en vez de la API, si no llega este encabezado.
  const headers: Record<string, string> = req.url.includes('.ngrok') ? { 'ngrok-skip-browser-warning': '1' } : {};
  if (token) headers['Authorization'] = `Bearer ${token}`;

  return next(req.clone({ setHeaders: headers })).pipe(
    catchError((err) => {
      if ((err.status === 401 || err.status === 402) && token) {
        session.clear();
        router.navigateByUrl(session.startUrl());
      }
      return throwError(() => err);
    }),
  );
};
