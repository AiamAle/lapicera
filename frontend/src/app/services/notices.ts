import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { Notice, NoticePayload } from '../models/notice';

@Injectable({
  providedIn: 'root',
})
export class Notices {
  constructor(private http: HttpClient) {}

  list(): Observable<Notice[]> {
    return this.http.get<Notice[]>(`${API_URL}/notices`);
  }

  create(data: NoticePayload): Observable<Notice> {
    return this.http.post<Notice>(`${API_URL}/notices`, data);
  }

  remove(id: number): Observable<void> {
    return this.http.delete<void>(`${API_URL}/notices/${id}`);
  }
}
