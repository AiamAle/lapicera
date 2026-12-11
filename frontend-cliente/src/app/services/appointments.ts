import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Appointment, BookingPayload, Service, StaffMember } from '../models/appointment';

/** Agendar desde la APP: servicios, quién atiende, horarios libres y sus citas. */
@Injectable({
  providedIn: 'root',
})
export class Appointments {
  private http = inject(HttpClient);

  services(): Observable<Service[]> {
    return this.http.get<Service[]>(`${API_URL}/client/services`);
  }

  staff(): Observable<StaffMember[]> {
    return this.http.get<StaffMember[]>(`${API_URL}/client/staff`);
  }

  /** Horarios libres ("HH:MM") de ese día; los calcula la nube con el horario, la duración y las citas ya apartadas. */
  slots(serviceId: number, date: string, userId: number | null): Observable<string[]> {
    const params: Record<string, string | number> = { service_id: serviceId, date };
    if (userId) params['user_id'] = userId;
    return this.http.get<string[]>(`${API_URL}/client/slots`, { params });
  }

  /** Sus citas de hoy en adelante. */
  mine(): Observable<Appointment[]> {
    return this.http.get<Appointment[]>(`${API_URL}/client/appointments`);
  }

  book(payload: BookingPayload): Observable<Appointment> {
    return this.http.post<Appointment>(`${API_URL}/client/appointments`, payload);
  }
}
