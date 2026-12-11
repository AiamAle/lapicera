import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Business } from '../models/business';

/** Catálogo público de papelerías: no necesita sesión. */
@Injectable({
  providedIn: 'root',
})
export class Businesses {
  private http = inject(HttpClient);

  search(term: string): Observable<Business[]> {
    return this.http.get<Business[]>(`${API_URL}/businesses`, { params: term ? { search: term } : {} });
  }

  get(id: number): Observable<Business> {
    return this.http.get<Business>(`${API_URL}/businesses/${id}`);
  }
}
