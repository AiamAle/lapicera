import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { Auth } from './auth';

export const authGuard: CanActivateFn = () => {
  const auth = inject(Auth);
  const router = inject(Router);

  if (auth.isAuthenticated()) {
    // El administrador de Lapicera no tiene negocio: su pantalla es el panel.
    return auth.user()?.role === 'superadmin' ? router.parseUrl('/plataforma') : true;
  }

  router.navigateByUrl('/login');
  return false;
};
