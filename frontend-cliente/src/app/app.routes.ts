import { inject } from '@angular/core';
import { Routes } from '@angular/router';
import { Session } from './core/session';
import { sessionGuard } from './core/session-guard';

/**
 * APP del cliente (fase 5). La liga que comparte cada papelería es /n/:id;
 * con sesión, las tres pestañas: Inicio, Agendar y Mi membresía.
 */
export const routes: Routes = [
  { path: '', pathMatch: 'full', redirectTo: () => inject(Session).startUrl() },
  {
    path: 'catalogo',
    loadComponent: () => import('./pages/catalogo/catalogo').then((m) => m.Catalogo),
  },
  {
    path: 'n/:id',
    loadComponent: () => import('./pages/entrar/entrar').then((m) => m.Entrar),
  },
  {
    path: '',
    loadComponent: () => import('./pages/tabs/tabs').then((m) => m.Tabs),
    canActivate: [sessionGuard],
    children: [
      {
        path: 'inicio',
        loadComponent: () => import('./pages/inicio/inicio').then((m) => m.Inicio),
      },
      {
        path: 'agendar',
        loadComponent: () => import('./pages/agendar/agendar').then((m) => m.Agendar),
      },
      {
        path: 'membresia',
        loadComponent: () => import('./pages/membresia/membresia').then((m) => m.Membresia),
      },
    ],
  },
  { path: '**', redirectTo: '' },
];
