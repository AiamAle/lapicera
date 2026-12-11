import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Category, Department } from '../models/category';

@Injectable({
  providedIn: 'root',
})
export class Categories {
  constructor(private http: HttpClient) {}

  list(): Observable<Category[]> {
    return this.http.get<Category[]>(`${API_URL}/categories`);
  }

  create(data: { name: string; department: Department }): Observable<Category> {
    return this.http.post<Category>(`${API_URL}/categories`, data);
  }

  /** El backend la bloquea (422) si todavía hay productos usando esta categoría. */
  delete(id: number): Observable<void> {
    return this.http.delete<void>(`${API_URL}/categories/${id}`);
  }
}
