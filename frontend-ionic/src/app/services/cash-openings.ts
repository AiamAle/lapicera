import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { API_URL } from '../core/config';
import { CashOpening } from '../models/cash-opening';

@Injectable({
  providedIn: 'root',
})
export class CashOpenings {
  constructor(private http: HttpClient) {}

  /**
   * null si nadie ha registrado el fondo con el que se abrió la caja en
   * `date`. Se manda la fecha calculada en el NAVEGADOR — antes esto no
   * mandaba fecha y dejaba que el backend usara su propio reloj de
   * servidor, y si el reloj/zona horaria del servidor no coincidía
   * exactamente con el del cajero, "hoy" podía ser un día distinto para
   * cada lado: el backend buscaba (o creaba) el registro bajo SU fecha,
   * mientras la pantalla de Cierre de Caja preguntaba por la fecha del
   * navegador, y el modal automático nunca coincidía con lo que se veía
   * ahí. Mismo tipo de bug que ya se corrigió en dateRangeFor().
   */
  today(date: string): Observable<CashOpening | null> {
    return this.http.get<CashOpening | null>(`${API_URL}/cash-openings/today`, { params: { date } });
  }

  create(openingAmount: number, date: string): Observable<CashOpening> {
    return this.http.post<CashOpening>(`${API_URL}/cash-openings`, { opening_amount: openingAmount, date });
  }

  /** Corrige el fondo inicial de `date` (admin-only) — a diferencia de create(), sí sobrescribe. */
  update(date: string, openingAmount: number): Observable<CashOpening> {
    return this.http.put<CashOpening>(`${API_URL}/cash-openings`, { date, opening_amount: openingAmount });
  }
}
