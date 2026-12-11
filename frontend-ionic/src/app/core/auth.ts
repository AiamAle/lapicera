import { Injectable, computed, inject, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Router } from '@angular/router';
import { Observable, tap } from 'rxjs';
import { API_URL } from './config';
import { Push } from './push';
import { User } from '../models/user';
import { Business } from '../models/business';

const TOKEN_KEY = 'pos_token';
const USER_KEY = 'pos_user';

interface LoginResponse {
  token: string;
  user: User;
}

/**
 * Estado de sesión en memoria (signals) respaldado por localStorage para
 * que no se pierda la sesión al recargar la página. No usamos cookies:
 * el backend autentica por token Bearer (Sanctum), así que no hay que
 * lidiar con CSRF ni con dominios "stateful".
 */
@Injectable({
  providedIn: 'root',
})
export class Auth {
  private readonly _user = signal<User | null>(this.readStoredUser());
  private readonly _token = signal<string | null>(localStorage.getItem(TOKEN_KEY));

  readonly user = this._user.asReadonly();
  readonly isAuthenticated = computed(() => this._token() !== null);
  readonly isAdmin = computed(() => this._user()?.role === 'admin');
  /** El aviso del backend cuando la mensualidad del negocio venció (402); lo muestra /suscripcion. */
  readonly subscriptionNotice = signal<string | null>(null);
  private push = inject(Push);

  constructor(
    private http: HttpClient,
    private router: Router,
  ) {}

  get token(): string | null {
    return this._token();
  }

  login(username: string, password: string): Observable<LoginResponse> {
    return this.http
      .post<LoginResponse>(`${API_URL}/login`, { username, password })
      .pipe(tap((res) => this.startSession(res)));
  }

  /** Registro de un negocio nuevo con el ID de suscripción que da el administrador de Lapicera: crea el negocio y a su dueño como admin, y entra de una vez. */
  register(data: {
    business_name: string;
    name: string;
    username: string;
    password: string;
    subscription_code: string;
  }): Observable<LoginResponse> {
    return this.http.post<LoginResponse>(`${API_URL}/register`, data).pipe(tap((res) => this.startSession(res)));
  }

  /** Trae al día el usuario y su negocio: la marca pudo cambiar desde otra compu. */
  refreshUser(): Observable<User> {
    return this.http.get<User>(`${API_URL}/me`).pipe(tap((user) => this.storeUser(user)));
  }

  /** Después de guardar "Mi negocio", para que el menú, el color y el ticket cambien al momento. */
  setBusiness(business: Business): void {
    const user = this._user();
    if (user) this.storeUser({ ...user, business });
  }

  private startSession(res: LoginResponse): void {
    this._token.set(res.token);
    localStorage.setItem(TOKEN_KEY, res.token);
    this.storeUser(res.user);
  }

  private storeUser(user: User): void {
    this._user.set(user);
    localStorage.setItem(USER_KEY, JSON.stringify(user));
  }

  logout(): void {
    const token = this._token();
    this._token.set(null);
    this._user.set(null);
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(USER_KEY);

    if (token) {
      // Best-effort: revoca el token en el servidor (y este celular deja de
      // recibir los avisos de la cuenta), pero no bloqueamos el logout local
      // esperando la respuesta. El header va explícito porque el
      // token ya se borró arriba y el interceptor ya no lo agrega.
      this.http
        .post(`${API_URL}/logout`, { endpoint: this.push.endpoint() }, { headers: { Authorization: `Bearer ${token}` } })
        .subscribe({ error: () => {} });
    }

    this.router.navigateByUrl('/login');
  }

  private readStoredUser(): User | null {
    const raw = localStorage.getItem(USER_KEY);
    return raw ? (JSON.parse(raw) as User) : null;
  }
}
