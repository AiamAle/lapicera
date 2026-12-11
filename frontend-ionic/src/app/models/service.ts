/** Servicio del catálogo del negocio (impresiones, engargolado, enmicado…), lo que después se agenda. */
export interface Service {
  id: number;
  name: string;
  price: string;
  duration_minutes: number;
  active: boolean;
}

export interface ServicePayload {
  name: string;
  price: number;
  duration_minutes: number;
}
