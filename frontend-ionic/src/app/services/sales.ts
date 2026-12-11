import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { PaymentMethod, Sale } from '../models/sale';

export interface CreateSalePayload {
  items: { product_id: number; quantity: number; discount_percent?: number }[];
  payment_method: PaymentMethod;
  amount_received?: number;
  customer_id?: number;
  apply_loyalty_discount?: boolean;
}

@Injectable({
  providedIn: 'root',
})
export class Sales {
  constructor(private http: HttpClient) {}

  create(payload: CreateSalePayload): Observable<Sale> {
    return this.http.post<Sale>(`${API_URL}/sales`, payload);
  }

  list(params: Record<string, string> = {}): Observable<{ data: Sale[]; total: number }> {
    return this.http.get<{ data: Sale[]; total: number }>(`${API_URL}/sales`, { params });
  }

  show(id: number): Observable<Sale> {
    return this.http.get<Sale>(`${API_URL}/sales/${id}`);
  }

  cancel(id: number, reason: string): Observable<Sale> {
    return this.http.post<Sale>(`${API_URL}/sales/${id}/cancel`, { reason });
  }

  /** CSV del historial de ventas (from/to opcionales, YYYY-MM-DD) — se abre directo en Excel. */
  export(from?: string, to?: string): Observable<Blob> {
    const params: Record<string, string> = {};
    if (from) params['from'] = from;
    if (to) params['to'] = to;
    return this.http.get(`${API_URL}/sales/export`, { params, responseType: 'blob' });
  }
}
