import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { BestSeller, Product, ProductAlert, ProductImportResult, ProductImportRow, ProductPayload } from '../models/product';

@Injectable({
  providedIn: 'root',
})
export class Products {
  constructor(private http: HttpClient) {}

  search(term: string): Observable<Product[]> {
    return this.http.get<Product[]>(`${API_URL}/products`, { params: { search: term } });
  }

  findByBarcode(barcode: string): Observable<Product> {
    return this.http.get<Product>(`${API_URL}/products/barcode/${encodeURIComponent(barcode)}`);
  }

  list(department?: string): Observable<Product[]> {
    return this.http.get<Product[]>(`${API_URL}/products`, {
      params: department ? { department } : {},
    });
  }

  get(id: number): Observable<Product> {
    return this.http.get<Product>(`${API_URL}/products/${id}`);
  }

  /** Varios productos en un solo request (ej. al recuperar una venta suspendida) en vez de un GET por cada uno. */
  getMany(ids: number[]): Observable<Product[]> {
    return this.http.get<Product[]>(`${API_URL}/products`, { params: { ids: ids.join(',') } });
  }

  alerts(): Observable<ProductAlert[]> {
    return this.http.get<ProductAlert[]>(`${API_URL}/products/alerts`);
  }

  bestSellers(department?: string, limit = 10): Observable<BestSeller[]> {
    return this.http.get<BestSeller[]>(`${API_URL}/products/best-sellers`, {
      params: { limit: String(limit), ...(department ? { department } : {}) },
    });
  }

  create(data: ProductPayload): Observable<Product> {
    return this.http.post<Product>(`${API_URL}/products`, data);
  }

  /** SKU que le tocaría al siguiente producto — para precargarlo en "Registrar producto". */
  nextSku(): Observable<{ sku: string }> {
    return this.http.get<{ sku: string }>(`${API_URL}/products/next-sku`);
  }

  update(id: number, data: Partial<ProductPayload>): Observable<Product> {
    return this.http.put<Product>(`${API_URL}/products/${id}`, data);
  }

  deactivate(id: number): Observable<void> {
    return this.http.delete<void>(`${API_URL}/products/${id}`);
  }

  /** FormData porque es un archivo — endpoint aparte del update() normal (que es JSON). */
  uploadPhoto(id: number, photo: File): Observable<Product> {
    const formData = new FormData();
    formData.append('photo', photo);
    return this.http.post<Product>(`${API_URL}/products/${id}/photo`, formData);
  }

  /** El Excel ya se parseó en el navegador (ver productos.ts) — aquí solo se manda el JSON. */
  importRows(rows: ProductImportRow[]): Observable<ProductImportResult> {
    return this.http.post<ProductImportResult>(`${API_URL}/products/import`, { rows });
  }
}
