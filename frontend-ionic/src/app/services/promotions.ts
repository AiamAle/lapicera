import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Promotion, PromotionPayload, PromotionsOverview } from '../models/promotion';

/** Promociones a los clientes de la APP (solo admin). */
@Injectable({
  providedIn: 'root',
})
export class Promotions {
  constructor(private http: HttpClient) {}

  overview(): Observable<PromotionsOverview> {
    return this.http.get<PromotionsOverview>(`${API_URL}/promotions`);
  }

  send(payload: PromotionPayload): Observable<Promotion> {
    return this.http.post<Promotion>(`${API_URL}/promotions`, payload);
  }
}
