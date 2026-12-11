import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Customer, CustomerPayload, LoyaltyBalance } from '../models/customer';

@Injectable({
  providedIn: 'root',
})
export class Customers {
  constructor(private http: HttpClient) {}

  search(term = ''): Observable<Customer[]> {
    return this.http.get<Customer[]>(`${API_URL}/customers`, {
      params: term ? { search: term } : {},
    });
  }

  create(data: CustomerPayload): Observable<Customer> {
    return this.http.post<Customer>(`${API_URL}/customers`, data);
  }

  update(id: number, data: Partial<CustomerPayload & { active: boolean }>): Observable<Customer> {
    return this.http.put<Customer>(`${API_URL}/customers/${id}`, data);
  }

  deactivate(id: number): Observable<void> {
    return this.http.delete<void>(`${API_URL}/customers/${id}`);
  }

  balance(id: number): Observable<LoyaltyBalance> {
    return this.http.get<LoyaltyBalance>(`${API_URL}/customers/${id}/balance`);
  }
}
