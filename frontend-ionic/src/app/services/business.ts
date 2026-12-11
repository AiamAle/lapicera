import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Business, BusinessPayload } from '../models/business';

/** Pantalla "Mi negocio": siempre es el negocio de quien inició sesión. */
@Injectable({
  providedIn: 'root',
})
export class Businesses {
  constructor(private http: HttpClient) {}

  update(payload: BusinessPayload): Observable<Business> {
    return this.http.put<Business>(`${API_URL}/business`, payload);
  }

  /** FormData porque es un archivo — endpoint aparte del update() normal (que es JSON). */
  uploadLogo(logo: File): Observable<Business> {
    const formData = new FormData();
    formData.append('logo', logo);
    return this.http.post<Business>(`${API_URL}/business/logo`, formData);
  }
}
