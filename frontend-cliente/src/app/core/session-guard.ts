import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { Session } from './session';

/** Sin sesión, a la pantalla de entrar de su papelería (o al catálogo si nunca abrió una). */
export const sessionGuard: CanActivateFn = () => {
  const session = inject(Session);
  return session.isLoggedIn() || inject(Router).parseUrl(session.startUrl());
};
