import { Injectable, computed, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Router } from '@angular/router';
import { Observable, tap } from 'rxjs';
import { API_URL } from './config';
import { Push } from './push';
import { Business } from '../models/business';
import { ClientProfile, ClientSession, RegisterPayload } from '../models/client';

const TOKEN_KEY = 'cliente_token';
const PROFILE_KEY = 'cliente_perfil';
/** La última papelería que abrió: la APP instalada arranca en "./" y con esto regresa a ella. */
const BUSINESS_KEY = 'cliente_negocio';

/**
 * Sesión del cliente, igual que Auth en frontend-ionic: signals respaldados
 * por localStorage y token Bearer de Sanctum. Una sesión es un cliente
 * dentro de una papelería; entrar a otra reemplaza la sesión.
 */
@Injectable({
  providedIn: 'root',
})
export class Session {
  private http = inject(HttpClient);
  private router = inject(Router);
  private push = inject(Push);

  private readonly _token = signal<string | null>(localStorage.getItem(TOKEN_KEY));
  private readonly _profile = signal<ClientProfile | null>(readJson(PROFILE_KEY));
  /** La papelería que se ve antes de entrar (su liga /n/:id). */
  private readonly _viewing = signal<Business | null>(null);

  readonly profile = this._profile.asReadonly();
  readonly isLoggedIn = computed(() => this._token() !== null);
  /** La papelería de la sesión o, sin sesión, la que se está viendo: de aquí salen el color, el logo y el nombre. */
  readonly business = computed(() => this._profile()?.business ?? this._viewing());

  get token(): string | null {
    return this._token();
  }

  view(business: Business | null): void {
    this._viewing.set(business);
    if (business) localStorage.setItem(BUSINESS_KEY, String(business.id));
  }

  login(businessId: number, login: string, password: string): Observable<ClientSession> {
    return this.http
      .post<ClientSession>(`${API_URL}/client/login`, { business_id: businessId, login, password })
      .pipe(tap((session) => this.start(session)));
  }

  register(payload: RegisterPayload): Observable<ClientSession> {
    return this.http.post<ClientSession>(`${API_URL}/client/register`, payload).pipe(tap((session) => this.start(session)));
  }

  /** Trae al día su perfil y la marca de la papelería (pudo cambiar el logo o el color). */
  refresh(): void {
    this.http.get<ClientProfile>(`${API_URL}/client/me`).subscribe({ next: (profile) => this.storeProfile(profile), error: () => {} });
  }

  /** A dónde arranca la APP: su cuenta, la última papelería que abrió o el catálogo. */
  startUrl(): string {
    if (this.isLoggedIn()) return '/inicio';
    const id = localStorage.getItem(BUSINESS_KEY);
    return id ? `/n/${id}` : '/catalogo';
  }

  logout(): void {
    const token = this._token();
    if (token) {
      // Header explícito: así no depende de que el interceptor lea el token antes de que clear() lo borre.
      // Con el endpoint, ese celular deja de recibir los avisos de esta cuenta.
      this.http
        .post(`${API_URL}/client/logout`, { endpoint: this.push.endpoint() }, { headers: { Authorization: `Bearer ${token}` } })
        .subscribe({ error: () => {} });
    }
    this.clear();
    this.router.navigateByUrl(this.startUrl());
  }

  /** Olvida la sesión sin avisar al servidor (el token ya no sirve: 401). */
  clear(): void {
    this._token.set(null);
    this._profile.set(null);
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(PROFILE_KEY);
  }

  private start(session: ClientSession): void {
    this._token.set(session.token);
    localStorage.setItem(TOKEN_KEY, session.token);
    localStorage.setItem(BUSINESS_KEY, String(session.customer.business.id));
    this.storeProfile(session.customer);
  }

  private storeProfile(profile: ClientProfile): void {
    this._profile.set(profile);
    localStorage.setItem(PROFILE_KEY, JSON.stringify(profile));
  }
}

function readJson<T>(key: string): T | null {
  const raw = localStorage.getItem(key);
  return raw ? (JSON.parse(raw) as T) : null;
}
