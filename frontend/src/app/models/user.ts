import { Business } from './business';

/** superadmin: el administrador de Lapicera (fase 7), sin negocio; entra a su panel /plataforma. */
export type UserRole = 'admin' | 'cajero' | 'superadmin';

export interface User {
  id: number;
  name: string;
  username: string;
  role: UserRole;
  /** Opcional: una sesión guardada antes de la fase 2 no lo trae hasta que se refresca con /me. */
  business?: Business;
  /** Fase 8: llave pública para activar los avisos push en el celular; null si el servidor no los tiene configurados. */
  push_key?: string | null;
}

/** Fila de la pantalla "Trabajadores" (distinta de User, que es la sesión actual). */
export interface Worker {
  id: number;
  name: string;
  username: string;
  role: UserRole;
  active: boolean;
}

/** Lo que se manda al crear/editar un trabajador. password es opcional al editar. */
export interface WorkerPayload {
  name: string;
  username: string;
  password?: string;
  role: UserRole;
  active?: boolean;
}
