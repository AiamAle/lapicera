import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Purchase, PurchasePayload } from '../models/purchase';

@Injectable({
  providedIn: 'root',
})
export class Purchases {
  constructor(private http: HttpClient) {}

  list(supplierId?: number): Observable<{ data: Purchase[]; total: number }> {
    return this.http.get<{ data: Purchase[]; total: number }>(`${API_URL}/purchases`, {
      params: supplierId ? { supplier_id: String(supplierId) } : {},
    });
  }

  create(data: PurchasePayload): Observable<Purchase> {
    return this.http.post<Purchase>(`${API_URL}/purchases`, data);
  }

  /** CSV de compras del periodo (mismo año/mes que el reporte) — se abre directo en Excel. */
  export(year: number, month?: number): Observable<Blob> {
    const params: Record<string, string> = { year: String(year) };
    if (month) params['month'] = String(month);
    return this.http.get(`${API_URL}/purchases/export`, { params, responseType: 'blob' });
  }
}
