import { Routes } from '@angular/router';
import { authGuard } from './core/auth-guard';
import { roleGuard } from './core/role-guard';

/**
 * Mismas rutas que frontend/ (PC) — mismos paths, mismos roles. Así el
 * backend, los enlaces "guardados" y las expectativas de quien use ambas
 * apps se comportan igual. Ver frontend-ionic/CONVENTIONS.md.
 */
export const routes: Routes = [
  {
    path: 'login',
    loadComponent: () => import('./pages/login/login').then((m) => m.Login),
  },
  {
    // Fase 7: panel del administrador de Lapicera (IDs de suscripción y renovaciones).
    path: 'plataforma',
    loadComponent: () => import('./pages/plataforma/plataforma').then((m) => m.Plataforma),
    canActivate: [roleGuard],
    data: { roles: ['superadmin'] },
  },
  {
    // Fase 7: aviso de mensualidad vencida (el backend responde 402 a todo lo demás).
    path: 'suscripcion',
    loadComponent: () => import('./pages/suscripcion/suscripcion').then((m) => m.Suscripcion),
    canActivate: [authGuard],
  },
  {
    path: '',
    loadComponent: () => import('./layout/shell/shell').then((m) => m.Shell),
    canActivate: [authGuard],
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'inicio' },
      {
        path: 'inicio',
        loadComponent: () => import('./pages/inicio/inicio').then((m) => m.Inicio),
        // A pedido: los números del negocio (ventas del día/semana, lo que
        // registra el sistema) ya no los ve un cajero — solo admin.
        canActivate: [roleGuard],
        data: { roles: ['admin'] },
      },
      {
        path: 'pos',
        loadComponent: () => import('./pages/pos/pos').then((m) => m.Pos),
      },
      {
        // Cajero y admin: los dos agendan y atienden citas.
        path: 'agenda',
        loadComponent: () => import('./pages/agenda/agenda').then((m) => m.Agenda),
      },
      {
        path: 'ventas',
        loadComponent: () => import('./pages/ventas/ventas').then((m) => m.Ventas),
      },
      {
        path: 'inventario',
        loadComponent: () => import('./pages/inventario/inventario').then((m) => m.Inventario),
        canActivate: [roleGuard],
        data: { roles: ['admin'] },
      },
      {
        path: 'consumibles',
        loadComponent: () => import('./pages/consumibles/consumibles').then((m) => m.Consumibles),
        canActivate: [roleGuard],
        data: { roles: ['admin'] },
      },
      {
        path: 'alertas',
        loadComponent: () => import('./pages/alertas/alertas').then((m) => m.Alertas),
        canActivate: [roleGuard],
        data: { roles: ['admin'] },
      },
      {
        path: 'productos',
        loadComponent: () => import('./pages/productos/productos').then((m) => m.Productos),
        canActivate: [roleGuard],
        data: { roles: ['admin'] },
      },
      {
        path: 'clientes',
        loadComponent: () => import('./pages/clientes/clientes').then((m) => m.Clientes),
        canActivate: [roleGuard],
        data: { roles: ['admin'] },
      },
      {
        path: 'membresias',
        loadComponent: () => import('./pages/membresias/membresias').then((m) => m.Membresias),
        canActivate: [roleGuard],
        data: { roles: ['admin'] },
      },
      {
        path: 'proveedores',
        loadComponent: () => import('./pages/proveedores/proveedores').then((m) => m.Proveedores),
        canActivate: [roleGuard],
        data: { roles: ['admin'] },
      },
      {
        path: 'reportes',
        loadComponent: () => import('./pages/reportes/reportes').then((m) => m.Reportes),
        canActivate: [roleGuard],
        data: { roles: ['admin'] },
      },
      {
        path: 'cierre-caja',
        loadComponent: () => import('./pages/cierre-caja/cierre-caja').then((m) => m.CierreCaja),
      },
      {
        path: 'suspendidas',
        loadComponent: () =>
          import('./pages/suspendidas/suspendidas').then((m) => m.Suspendidas),
      },
      {
        path: 'avisos',
        loadComponent: () => import('./pages/avisos/avisos').then((m) => m.Avisos),
      },
      {
        path: 'trabajadores',
        loadComponent: () =>
          import('./pages/trabajadores/trabajadores').then((m) => m.Trabajadores),
        canActivate: [roleGuard],
        data: { roles: ['admin'] },
      },
      {
        path: 'mi-negocio',
        loadComponent: () => import('./pages/mi-negocio/mi-negocio').then((m) => m.MiNegocio),
        canActivate: [roleGuard],
        data: { roles: ['admin'] },
      },
    ],
  },
  { path: '**', redirectTo: 'inicio' },
];
