import { Component, OnDestroy, OnInit, computed, inject, signal } from '@angular/core';
import { formatDate } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { Auth } from '../../core/auth';
import { API_URL } from '../../core/config';
import { Notices } from '../../services/notices';
import { noticeTypeLabel } from '../../models/notice';
import { Appointments } from '../../services/appointments';
import { appointmentSummary } from '../../models/appointment';
import { CashOpenings } from '../../services/cash-openings';
import { dateRangeFor } from '../../core/date-range';

/** "Hoy" calculado en el navegador — ver el comentario en CashOpenings.today(). */
const TODAY = dateRangeFor('today').to!;

interface NavChild {
  path: string;
  label: string;
  adminOnly: boolean;
}

interface NavGroup {
  key: string;
  label: string;
  icon: string;
  children: NavChild[];
}

/** Qué tan seguido se revisa si hay avisos nuevos. */
const POLL_MS = 20000;
/** Cuánto tarda en desaparecer sola una notificación no atendida. */
const TOAST_MS = 8000;

/** Notificación en pantalla: un aviso nuevo o una cita que apartó un cliente desde su APP (fase 8). */
interface Toast {
  key: string;
  badge: string;
  message: string;
  meta: string;
  link: string;
}

@Component({
  selector: 'app-shell',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, FormsModule],
  templateUrl: './shell.html',
  styleUrl: './shell.scss',
})
export class Shell implements OnInit, OnDestroy {
  private noticesApi = inject(Notices);
  private cashOpeningsApi = inject(CashOpenings);
  private appointmentsApi = inject(Appointments);
  private pollHandle?: ReturnType<typeof setInterval>;
  /** IDs ya vistos — evita re-notificar y (en la primera pasada) avisar de avisos que ya existían antes de entrar. */
  private knownIds = new Set<number>();
  private baselineReady = false;
  /** Lo mismo para las citas que apartan los clientes: undefined hasta la primera pasada (la línea base). */
  private knownAppointmentIds?: Set<number>;

  protected readonly toasts = signal<Toast[]>([]);
  protected readonly typeLabel = noticeTypeLabel;

  // Fondo con el que se abrió la caja hoy — se pregunta una sola vez al
  // día, a quien sea el primero en entrar (cajero o admin).
  protected readonly showOpeningPrompt = signal(false);
  protected readonly openingAmountInput = signal<number | null>(null);
  protected readonly savingOpening = signal(false);
  protected readonly openingSaveError = signal(false);

  /** Menú lateral agrupado por tema (como un menú desplegable) en vez de una lista plana de 14 ítems sueltos. */
  readonly navGroups: NavGroup[] = [
    {
      key: 'ventas',
      label: 'VENTAS',
      icon: '🛒',
      children: [
        { path: '/pos', label: 'Punto de Venta', adminOnly: false },
        { path: '/ventas', label: 'Ventas', adminOnly: false },
        { path: '/suspendidas', label: 'Suspendidas', adminOnly: false },
        { path: '/cierre-caja', label: 'Cierre de Caja', adminOnly: false },
      ],
    },
    {
      key: 'inventario',
      label: 'INVENTARIO',
      icon: '📦',
      children: [
        { path: '/productos', label: 'Productos', adminOnly: true },
        { path: '/inventario', label: 'Inventario', adminOnly: true },
        { path: '/consumibles', label: 'Dulcería y Calcetería', adminOnly: true },
      ],
    },
    {
      key: 'personas',
      label: 'PERSONAS',
      icon: '👥',
      children: [
        { path: '/clientes', label: 'Clientes', adminOnly: true },
        { path: '/membresias', label: 'Membresías', adminOnly: true },
        { path: '/proveedores', label: 'Proveedores', adminOnly: true },
        { path: '/trabajadores', label: 'Trabajadores', adminOnly: true },
      ],
    },
    {
      key: 'notificaciones',
      label: 'NOTIFICACIONES',
      icon: '🔔',
      children: [
        { path: '/avisos', label: 'Avisos', adminOnly: false },
        { path: '/alertas', label: 'Alertas', adminOnly: true },
      ],
    },
  ];

  /** Cada grupo con sus hijos ya filtrados por rol — el grupo entero se oculta si no le queda ningún hijo (ej. "Personas" para un cajero). */
  readonly visibleGroups = computed(() =>
    this.navGroups
      .map((g) => ({ ...g, children: g.children.filter((c) => !c.adminOnly || this.auth.isAdmin()) }))
      .filter((g) => g.children.length > 0),
  );

  /** Qué grupos están cerrados — por default todos cerrados; se abren picándole a la flecha. */
  private readonly collapsedGroups = signal<Set<string>>(
    new Set(this.navGroups.map((g) => g.key)),
  );

  readonly logoSrc = computed(() => {
    const url = this.auth.user()?.business?.logo_url;
    return url ? API_URL + url : null;
  });

  constructor(public auth: Auth) {}

  ngOnInit(): void {
    // Nombre, logo y color del negocio al día (la sesión guardada puede ser de antes de un cambio).
    this.auth.refreshUser().subscribe({ error: () => {} });
    const poll = () => {
      this.checkNotices();
      this.checkAppointments();
    };
    poll();
    this.pollHandle = setInterval(poll, POLL_MS);
    this.checkCashOpening();
  }

  ngOnDestroy(): void {
    if (this.pollHandle) clearInterval(this.pollHandle);
  }

  isCollapsed(key: string): boolean {
    return this.collapsedGroups().has(key);
  }

  toggleGroup(key: string): void {
    this.collapsedGroups.update((set) => {
      const next = new Set(set);
      if (next.has(key)) next.delete(key);
      else next.add(key);
      return next;
    });
  }

  logout(): void {
    this.auth.logout();
  }

  dismissToast(key: string): void {
    this.toasts.update((list) => list.filter((t) => t.key !== key));
  }

  /** "Ahora no": se deja de preguntar en esta sesión, pero como no se guardó nada, la próxima vez que se entre lo vuelve a pedir. */
  dismissOpeningPrompt(): void {
    this.showOpeningPrompt.set(false);
    this.openingSaveError.set(false);
  }

  saveOpening(): void {
    const amount = this.openingAmountInput();
    if (amount === null) return;

    this.savingOpening.set(true);
    this.openingSaveError.set(false);
    this.cashOpeningsApi.create(amount, TODAY).subscribe({
      next: () => {
        this.savingOpening.set(false);
        this.showOpeningPrompt.set(false);
      },
      error: () => {
        this.savingOpening.set(false);
        this.openingSaveError.set(true);
      },
    });
  }

  /**
   * Se pregunta una sola vez al día — si ya hay un CashOpening para hoy (lo
   * haya registrado quien sea), no se pide de nuevo. Si la revisión falla
   * (por ejemplo, backend caído o migraciones sin correr), antes esto se
   * tragaba el error en silencio y el modal simplemente nunca aparecía, sin
   * ninguna pista de qué pasó. Ahora, ante un error, se asume que SÍ hace
   * falta preguntar — es la opción segura: si en realidad ya existía un
   * fondo para hoy, el backend lo detecta por su cuenta (firstOrCreate por
   * fecha) y el monto que se vuelva a mandar simplemente no se usa.
   */
  private checkCashOpening(): void {
    this.cashOpeningsApi.today(TODAY).subscribe({
      next: (opening) => {
        // eslint-disable-next-line no-console
        console.log('[fondo inicial] typeof:', typeof opening, '| JSON:', JSON.stringify(opening));
        // Antes esto checaba "if (!opening)" — pero en la consola del
        // usuario la respuesta de "no hay nada registrado" llegaba como un
        // objeto vacío (algo tipo {}), no como null, y en JavaScript un
        // objeto vacío ES verdadero (!{} === false), así que el aviso
        // nunca se mostraba. Cierre de Caja nunca tuvo este problema
        // porque ahí siempre se checó un campo puntual (opening_amount ==
        // null), no el objeto completo. Aquí se hace lo mismo: solo cuenta
        // como "ya registrado" si de verdad trae un id.
        if (!opening?.id) this.showOpeningPrompt.set(true);
      },
      error: (err) => {
        // 401/402: el interceptor ya lo está sacando (al login o al aviso de suscripción vencida).
        // Abrir el modal aquí lo dejaba encima de esa pantalla en el celular.
        if (err.status === 401 || err.status === 402) return;
        // eslint-disable-next-line no-console
        console.error('No se pudo revisar el fondo inicial del día (GET /cash-openings/today):', err);
        this.showOpeningPrompt.set(true);
      },
    });
  }

  /**
   * El backend ya filtra /notices por rol (un cajero solo recibe los
   * "aviso_admin"), así que este polling no necesita filtrar nada aparte —
   * lo mismo que ve la pantalla de Avisos es lo que puede llegar como
   * notificación. La primera pasada solo establece la línea base (no
   * notifica avisos que ya existían antes de entrar); de ahí en más, todo
   * lo nuevo se muestra como toast, menos lo que uno mismo acaba de crear.
   */
  private checkNotices(): void {
    this.noticesApi.list().subscribe((list) => {
      if (!this.baselineReady) {
        list.forEach((n) => this.knownIds.add(n.id));
        this.baselineReady = true;
        return;
      }

      const myId = this.auth.user()?.id;
      const fresh = list.filter((n) => !this.knownIds.has(n.id) && n.creator?.id !== myId);
      list.forEach((n) => this.knownIds.add(n.id));

      fresh.forEach((n) =>
        this.showToast({
          key: `aviso-${n.id}`,
          badge: this.typeLabel(n.type),
          message: n.message,
          meta: n.creator?.name ?? '—',
          link: '/avisos',
        }),
      );
    });
  }

  /** Fase 8: las citas que aparta un cliente desde su APP (al dueño todas; al empleado, las que eligieron con él). */
  private checkAppointments(): void {
    const until = new Date();
    until.setDate(until.getDate() + 14); // la APP del cliente aparta hasta dos semanas adelante
    this.appointmentsApi.list(TODAY, formatDate(until, 'yyyy-MM-dd', 'en-US')).subscribe((list) => {
      const myId = this.auth.user()?.id;
      const mine = list.filter((a) => a.created_by === null && (this.auth.isAdmin() || a.user_id === myId));
      const known = this.knownAppointmentIds;
      this.knownAppointmentIds = new Set(mine.map((a) => a.id));
      if (!known) return;

      mine
        .filter((a) => !known.has(a.id))
        .forEach((a) =>
          this.showToast({
            key: `cita-${a.id}`,
            badge: 'Nueva cita',
            message: appointmentSummary(a),
            meta: a.staff ? `Atiende ${a.staff.name}` : 'Desde la APP del cliente',
            link: '/agenda',
          }),
        );
    });
  }

  private showToast(toast: Toast): void {
    this.toasts.update((list) => [...list, toast]);
    setTimeout(() => this.dismissToast(toast.key), TOAST_MS);
  }
}
