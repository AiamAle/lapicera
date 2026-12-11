import { Component, OnDestroy, OnInit, computed, inject, signal } from '@angular/core';
import { formatDate } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink, RouterLinkActive } from '@angular/router';
import {
  IonButton,
  IonContent,
  IonFooter,
  IonHeader,
  IonIcon,
  IonInput,
  IonItem,
  IonLabel,
  IonList,
  IonMenu,
  IonMenuToggle,
  IonModal,
  IonRouterOutlet,
  IonSplitPane,
  IonTitle,
  IonToolbar,
  ToastController,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import {
  barChartOutline,
  calendarOutline,
  cartOutline,
  chevronDownOutline,
  checkmarkCircleOutline,
  chevronForwardOutline,
  cubeOutline,
  homeOutline,
  logOutOutline,
  notificationsOutline,
  peopleOutline,
  storefrontOutline,
} from 'ionicons/icons';
import { Auth } from '../../core/auth';
import { API_URL } from '../../core/config';
import { Push } from '../../core/push';
import { Notices } from '../../services/notices';
import { noticeTypeLabel } from '../../models/notice';
import { Appointments } from '../../services/appointments';
import { appointmentSummary } from '../../models/appointment';
import { CashOpenings } from '../../services/cash-openings';
import { dateRangeFor } from '../../core/date-range';

addIcons({
  'home-outline': homeOutline,
  'calendar-outline': calendarOutline,
  'cart-outline': cartOutline,
  'cube-outline': cubeOutline,
  'people-outline': peopleOutline,
  'notifications-outline': notificationsOutline,
  'bar-chart-outline': barChartOutline,
  'checkmark-circle-outline': checkmarkCircleOutline,
  'chevron-forward-outline': chevronForwardOutline,
  'chevron-down-outline': chevronDownOutline,
  'log-out-outline': logOutOutline,
  'storefront-outline': storefrontOutline,
});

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

@Component({
  selector: 'app-shell',
  imports: [
    FormsModule,
    RouterLink,
    RouterLinkActive,
    IonSplitPane,
    IonMenu,
    IonHeader,
    IonToolbar,
    IonTitle,
    IonContent,
    IonFooter,
    IonList,
    IonItem,
    IonLabel,
    IonIcon,
    IonButton,
    IonMenuToggle,
    IonRouterOutlet,
    IonModal,
    IonInput,
  ],
  templateUrl: './shell.html',
  styleUrl: './shell.scss',
})
export class Shell implements OnInit, OnDestroy {
  private noticesApi = inject(Notices);
  private cashOpeningsApi = inject(CashOpenings);
  private toastCtrl = inject(ToastController);
  private router = inject(Router);
  private appointmentsApi = inject(Appointments);
  protected push = inject(Push);
  protected readonly enablingPush = signal(false);
  private pollHandle?: ReturnType<typeof setInterval>;
  /** IDs ya vistos — evita re-notificar y (en la primera pasada) avisar de avisos que ya existían antes de entrar. */
  private knownIds = new Set<number>();
  private baselineReady = false;
  /** Lo mismo para las citas que apartan los clientes: undefined hasta la primera pasada (la línea base). */
  private knownAppointmentIds?: Set<number>;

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
      icon: 'cart-outline',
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
      icon: 'cube-outline',
      children: [
        { path: '/productos', label: 'Productos', adminOnly: true },
        { path: '/inventario', label: 'Inventario', adminOnly: true },
        { path: '/consumibles', label: 'Dulcería y Calcetería', adminOnly: true },
      ],
    },
    {
      key: 'personas',
      label: 'PERSONAS',
      icon: 'people-outline',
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
      icon: 'notifications-outline',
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
    this.push.sync();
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

  /** Directo del botón: en iPhone el permiso solo se puede pedir en la misma pulsación. */
  async enablePush(key: string): Promise<void> {
    this.enablingPush.set(true);
    try {
      await this.push.enable(key);
    } catch {
      this.showToast('Avisos', 'No se pudieron activar los avisos. Revisa tu internet e intenta de nuevo.', null);
    } finally {
      this.enablingPush.set(false);
    }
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
   * (por ejemplo, backend caído), se asume que SÍ hace falta preguntar — es
   * la opción segura: si en realidad ya existía un fondo para hoy, el
   * backend lo detecta por su cuenta (firstOrCreate por fecha) y el monto
   * que se vuelva a mandar simplemente no se usa.
   *
   * Ojo con "if (!opening)": la respuesta de "no hay nada registrado today"
   * llega como un objeto vacío ({}), no como null, y en JavaScript un
   * objeto vacío ES verdadero. Por eso se checa un campo puntual
   * (opening?.id), igual que hace Cierre de Caja con opening_amount.
   */
  private checkCashOpening(): void {
    this.cashOpeningsApi.today(TODAY).subscribe({
      next: (opening) => {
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
   * El backend ya filtra /notices por rol, así que este polling no
   * necesita filtrar nada aparte. La primera pasada solo establece la
   * línea base (no notifica avisos que ya existían antes de entrar); de
   * ahí en más, todo lo nuevo se muestra como un ion-toast nativo, menos
   * lo que uno mismo acaba de crear.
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

      fresh.forEach((n) => this.showToast(this.typeLabel(n.type), n.message, '/avisos'));
    });
  }

  /**
   * Fase 8: las citas que aparta un cliente desde su APP (al dueño todas; al
   * empleado, las que eligieron con él). Si este celular ya tiene los avisos
   * push activados, el aviso ya llegó por ahí y aquí no se repite.
   */
  private checkAppointments(): void {
    const until = new Date();
    until.setDate(until.getDate() + 14); // la APP del cliente aparta hasta dos semanas adelante
    this.appointmentsApi.list(TODAY, formatDate(until, 'yyyy-MM-dd', 'en-US')).subscribe((list) => {
      const myId = this.auth.user()?.id;
      const mine = list.filter((a) => a.created_by === null && (this.auth.isAdmin() || a.user_id === myId));
      const known = this.knownAppointmentIds;
      this.knownAppointmentIds = new Set(mine.map((a) => a.id));
      if (!known || this.push.state() === 'on') return;

      mine.filter((a) => !known.has(a.id)).forEach((a) => this.showToast('Nueva cita', appointmentSummary(a), '/agenda'));
    });
  }

  private async showToast(header: string, message: string, link: string | null): Promise<void> {
    const toast = await this.toastCtrl.create({
      header,
      message,
      duration: TOAST_MS,
      position: 'top',
      color: link ? 'primary' : 'danger',
      buttons: link ? [{ text: 'Ver', handler: () => this.router.navigateByUrl(link) }] : [],
    });
    await toast.present();
  }
}
