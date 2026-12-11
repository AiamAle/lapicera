import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Promotion } from '../models/promotion';

@Injectable({
  providedIn: 'root',
})
export class Promotions {
  private http = inject(HttpClient);

  /** Las del último mes: se ven en Inicio aunque el cliente no haya activado las notificaciones. */
  recent(): Observable<Promotion[]> {
    return this.http.get<Promotion[]>(`${API_URL}/client/promotions`);
  }
}
