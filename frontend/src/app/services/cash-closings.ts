import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { CashClosing, CashClosingPayload, CashClosingSummary } from '../models/cash-closing';

@Injectable({
  providedIn: 'root',
})
export class CashClosings {
  constructor(private http: HttpClient) {}

  summary(date: string): Observable<CashClosingSummary> {
    return this.http.get<CashClosingSummary>(`${API_URL}/cash-closings/summary`, { params: { date } });
  }

  list(): Observable<CashClosing[]> {
    return this.http.get<CashClosing[]>(`${API_URL}/cash-closings`);
  }

  create(payload: CashClosingPayload): Observable<CashClosing> {
    return this.http.post<CashClosing>(`${API_URL}/cash-closings`, payload);
  }

  /** CSV completo del corte de un día: resumen (fondo/gastos/diferencia) + detalle de ventas. */
  export(date: string): Observable<Blob> {
    return this.http.get(`${API_URL}/cash-closings/export`, { params: { date }, responseType: 'blob' });
  }
}
