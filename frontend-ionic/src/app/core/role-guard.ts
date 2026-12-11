import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { Auth } from './auth';
import { UserRole } from '../models/user';

/**
 * Restringe una ruta a ciertos roles. Se declara en la ruta con:
 *   { path: 'productos', canActivate: [roleGuard], data: { roles: ['admin'] } }
 */
export const roleGuard: CanActivateFn = (route) => {
  const auth = inject(Auth);
  const router = inject(Router);
  const allowedRoles = (route.data['roles'] as UserRole[] | undefined) ?? [];

  if (auth.user() && allowedRoles.includes(auth.user()!.role)) {
    return true;
  }

  // Inicio ahora es solo de admin — a un cajero sin permiso se le manda al
  // Punto de Venta (su pantalla de siempre), no a Inicio (lo rebotaría otra vez).
  router.navigateByUrl(auth.isAdmin() ? '/inicio' : '/pos');
  return false;
};
