import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { PaymentMethod } from '../models/sale';
import { SupplierPurchaseReport } from '../models/purchase';

export interface DailySales {
  date: string;
  total: number;
  count: number;
}

export interface PaymentMethodTotal {
  payment_method: PaymentMethod;
  total: number;
  count: number;
}

/** Fila del ranking de vendedores (GET /sales/by-seller). */
export interface SellerTotal {
  id: number;
  name: string;
  total: number;
  count: number;
}

@Injectable({
  providedIn: 'root',
})
export class Reports {
  constructor(private http: HttpClient) {}

  /** Totales de venta por día — los últimos `days` días (incluye hoy). */
  salesByDay(days = 7): Observable<DailySales[]> {
    return this.http.get<DailySales[]>(`${API_URL}/sales/by-day`, { params: { days: String(days) } });
  }

  byPaymentMethod(days = 30): Observable<PaymentMethodTotal[]> {
    return this.http.get<PaymentMethodTotal[]>(`${API_URL}/sales/by-payment-method`, {
      params: { days: String(days) },
    });
  }

  /** Total vendido por cada cajero — alimenta Top Vendedores. from/to opcionales (YYYY-MM-DD). */
  bySeller(from?: string, to?: string): Observable<SellerTotal[]> {
    const params: Record<string, string> = {};
    if (from) params['from'] = from;
    if (to) params['to'] = to;
    return this.http.get<SellerTotal[]>(`${API_URL}/sales/by-seller`, { params });
  }

  purchasesReport(year: number, month?: number): Observable<SupplierPurchaseReport[]> {
    return this.http.get<SupplierPurchaseReport[]>(`${API_URL}/purchases/report`, {
      params: month ? { year: String(year), month: String(month) } : { year: String(year) },
    });
  }
}
