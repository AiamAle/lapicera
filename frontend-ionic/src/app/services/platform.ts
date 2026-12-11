import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { PlatformOverview, SubscriptionCode } from '../models/platform';

/** Panel del administrador de Lapicera (rol superadmin): IDs de suscripción y renovaciones. */
@Injectable({
  providedIn: 'root',
})
export class PlatformApi {
  constructor(private http: HttpClient) {}

  overview(): Observable<PlatformOverview> {
    return this.http.get<PlatformOverview>(`${API_URL}/platform/overview`);
  }

  issue(months: number, note: string | null): Observable<SubscriptionCode> {
    return this.http.post<SubscriptionCode>(`${API_URL}/platform/codes`, { months, note });
  }

  renew(businessId: number, months: number): Observable<PlatformOverview> {
    return this.http.post<PlatformOverview>(`${API_URL}/platform/businesses/${businessId}/renew`, { months });
  }

  cancel(codeId: number): Observable<void> {
    return this.http.delete<void>(`${API_URL}/platform/codes/${codeId}`);
  }
}
