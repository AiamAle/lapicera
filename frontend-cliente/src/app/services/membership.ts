import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { MembershipSummary } from '../models/membership';

@Injectable({
  providedIn: 'root',
})
export class MembershipApi {
  private http = inject(HttpClient);

  /** Su membresía, los planes, su saldo de cliente frecuente y sus visitas. */
  summary(): Observable<MembershipSummary> {
    return this.http.get<MembershipSummary>(`${API_URL}/client/membership`);
  }
}
