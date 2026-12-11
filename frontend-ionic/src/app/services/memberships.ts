import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Membership, MembershipPayload, MembershipPlan, MembershipPlanPayload } from '../models/membership';

/** Planes de membresía y su asignación a clientes (solo admin). */
@Injectable({
  providedIn: 'root',
})
export class Memberships {
  constructor(private http: HttpClient) {}

  plans(): Observable<MembershipPlan[]> {
    return this.http.get<MembershipPlan[]>(`${API_URL}/membership-plans`);
  }

  createPlan(payload: MembershipPlanPayload): Observable<MembershipPlan> {
    return this.http.post<MembershipPlan>(`${API_URL}/membership-plans`, payload);
  }

  updatePlan(id: number, payload: MembershipPlanPayload): Observable<MembershipPlan> {
    return this.http.put<MembershipPlan>(`${API_URL}/membership-plans/${id}`, payload);
  }

  /** Lo desactiva: las membresías ya vendidas lo siguen usando. */
  deletePlan(id: number): Observable<void> {
    return this.http.delete<void>(`${API_URL}/membership-plans/${id}`);
  }

  /** El periodo más reciente de cada cliente, lo que vence primero arriba. */
  list(): Observable<Membership[]> {
    return this.http.get<Membership[]>(`${API_URL}/memberships`);
  }

  /** Asignar y renovar son la misma llamada: si sigue vigente, el periodo nuevo empieza al terminar el actual. */
  assign(payload: MembershipPayload): Observable<Membership> {
    return this.http.post<Membership>(`${API_URL}/memberships`, payload);
  }
}
