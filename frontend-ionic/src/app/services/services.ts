import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Service, ServicePayload } from '../models/service';

/** Catálogo de servicios del negocio. "Eliminar" lo desactiva, igual que Productos. */
@Injectable({
  providedIn: 'root',
})
export class Services {
  constructor(private http: HttpClient) {}

  list(): Observable<Service[]> {
    return this.http.get<Service[]>(`${API_URL}/services`);
  }

  create(payload: ServicePayload): Observable<Service> {
    return this.http.post<Service>(`${API_URL}/services`, payload);
  }

  update(id: number, payload: ServicePayload): Observable<Service> {
    return this.http.put<Service>(`${API_URL}/services/${id}`, payload);
  }

  delete(id: number): Observable<void> {
    return this.http.delete<void>(`${API_URL}/services/${id}`);
  }
}
