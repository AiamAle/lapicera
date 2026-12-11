import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Appointment, AppointmentChanges, AppointmentPayload } from '../models/appointment';

/** Agenda del negocio: cajero y admin ven, agendan, asignan empleado y cambian el estatus. */
@Injectable({
  providedIn: 'root',
})
export class Appointments {
  constructor(private http: HttpClient) {}

  /** Citas de un día (YYYY-MM-DD, hora local), en orden de hora. */
  /** Las de un día o, con `to`, las de un rango de días (YYYY-MM-DD). */
  list(from: string, to = from): Observable<Appointment[]> {
    return this.http.get<Appointment[]>(`${API_URL}/appointments`, { params: { from, to } });
  }

  create(payload: AppointmentPayload): Observable<Appointment> {
    return this.http.post<Appointment>(`${API_URL}/appointments`, payload);
  }

  update(id: number, changes: AppointmentChanges): Observable<Appointment> {
    return this.http.put<Appointment>(`${API_URL}/appointments/${id}`, changes);
  }
}
