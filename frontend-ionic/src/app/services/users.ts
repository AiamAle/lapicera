import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Worker, WorkerPayload } from '../models/user';
import { StaffMember } from '../models/appointment';

@Injectable({
  providedIn: 'root',
})
export class Users {
  constructor(private http: HttpClient) {}

  list(): Observable<Worker[]> {
    return this.http.get<Worker[]>(`${API_URL}/users`);
  }

  create(data: WorkerPayload): Observable<Worker> {
    return this.http.post<Worker>(`${API_URL}/users`, data);
  }

  update(id: number, data: Partial<WorkerPayload>): Observable<Worker> {
    return this.http.put<Worker>(`${API_URL}/users/${id}`, data);
  }

  deactivate(id: number): Observable<void> {
    return this.http.delete<void>(`${API_URL}/users/${id}`);
  }

  /** Empleados activos (id y nombre) para asignarles citas; a diferencia de list(), también lo puede pedir un cajero. */
  staff(): Observable<StaffMember[]> {
    return this.http.get<StaffMember[]>(`${API_URL}/staff`);
  }
}
