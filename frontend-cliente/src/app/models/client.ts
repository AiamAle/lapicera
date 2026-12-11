import { Business } from './business';

/** El cliente con sesión y la papelería a la que pertenece (GET /client/me). */
export interface ClientProfile {
  id: number;
  name: string;
  customer_number: string;
  phone: string | null;
  email: string | null;
  business: Business;
  /** Llave pública para activar las notificaciones push; null si el servidor no las tiene configuradas. */
  push_key: string | null;
}

export interface ClientSession {
  token: string;
  customer: ClientProfile;
}

export interface RegisterPayload {
  business_id: number;
  name: string;
  phone: string;
  email: string | null;
  password: string;
}
