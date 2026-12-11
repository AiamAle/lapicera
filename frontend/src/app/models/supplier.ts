export interface Supplier {
  id: number;
  name: string;
  contact_name: string | null;
  phone: string | null;
  email: string | null;
  /** Clave de producto/servicio del catálogo SAT — para facturar. */
  clave_sat: string | null;
}

export interface SupplierPayload {
  name: string;
  contact_name: string | null;
  phone: string | null;
  email: string | null;
  clave_sat: string | null;
}
