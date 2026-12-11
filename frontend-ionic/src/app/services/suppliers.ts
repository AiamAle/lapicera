import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Supplier, SupplierPayload } from '../models/supplier';

@Injectable({
  providedIn: 'root',
})
export class Suppliers {
  constructor(private http: HttpClient) {}

  list(): Observable<Supplier[]> {
    return this.http.get<Supplier[]>(`${API_URL}/suppliers`);
  }

  create(data: SupplierPayload): Observable<Supplier> {
    return this.http.post<Supplier>(`${API_URL}/suppliers`, data);
  }

  update(id: number, data: SupplierPayload): Observable<Supplier> {
    return this.http.put<Supplier>(`${API_URL}/suppliers/${id}`, data);
  }

  /**
   * Borrado real (no hay "desactivar" para proveedores). Nunca se bloquea
   * por productos o compras ligadas: el backend los desliga solo
   * (supplier_id a null) en vez de bloquear — ni los productos ni las
   * compras se borran, solo dejan de tener proveedor asignado.
   */
  delete(id: number): Observable<void> {
    return this.http.delete<void>(`${API_URL}/suppliers/${id}`);
  }
}
