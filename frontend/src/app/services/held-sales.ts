import { Injectable, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { HeldSale, HeldSalePayload } from '../models/held-sale';

@Injectable({
  providedIn: 'root',
})
export class HeldSales {
  constructor(private http: HttpClient) {}

  /**
   * Carrito recuperado en espera de que el Punto de Venta lo cargue. Vive
   * aquí (no en localStorage/query params) porque es un dato de un solo
   * uso: se lee una vez al entrar a /pos y se limpia de inmediato.
   */
  private readonly _pendingRecovery = signal<HeldSale | null>(null);

  list(): Observable<HeldSale[]> {
    return this.http.get<HeldSale[]>(`${API_URL}/held-sales`);
  }

  create(data: HeldSalePayload): Observable<HeldSale> {
    return this.http.post<HeldSale>(`${API_URL}/held-sales`, data);
  }

  /** El backend ya no borra al resolver — guarda el estado final para el historial exportable. */
  private resolve(id: number, status: 'recuperada' | 'descartada'): Observable<void> {
    return this.http.delete<void>(`${API_URL}/held-sales/${id}`, { body: { status } });
  }

  discard(id: number): Observable<void> {
    return this.resolve(id, 'descartada');
  }

  markRecovered(id: number): Observable<void> {
    return this.resolve(id, 'recuperada');
  }

  /** Historial de suspendidas ya resueltas (vendidas o descartadas) — CSV. */
  export(from?: string, to?: string): Observable<Blob> {
    const params: Record<string, string> = {};
    if (from) params['from'] = from;
    if (to) params['to'] = to;
    return this.http.get(`${API_URL}/held-sales/export`, { params, responseType: 'blob' });
  }

  queueForRecovery(heldSale: HeldSale): void {
    this._pendingRecovery.set(heldSale);
  }

  /** Se consume una sola vez: al leerlo, lo vacía. */
  consumePendingRecovery(): HeldSale | null {
    const value = this._pendingRecovery();
    this._pendingRecovery.set(null);
    return value;
  }
}
