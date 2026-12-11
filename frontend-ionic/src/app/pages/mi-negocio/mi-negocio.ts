import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import {
  IonButton,
  IonButtons,
  IonContent,
  IonHeader,
  IonIcon,
  IonInput,
  IonItem,
  IonLabel,
  IonList,
  IonMenuButton,
  IonText,
  IonTitle,
  IonToggle,
  IonToolbar,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import { imageOutline } from 'ionicons/icons';
import { Auth } from '../../core/auth';
import { API_URL, CLIENT_APP_URL } from '../../core/config';
import { contrastWithWhite } from '../../core/brand';
import { Businesses } from '../../services/business';
import { Services } from '../../services/services';
import { Promotions } from '../../services/promotions';
import { Business, OpeningDay } from '../../models/business';
import { Service } from '../../models/service';
import { Promotion } from '../../models/promotion';

addIcons({ 'image-outline': imageOutline });

const DAYS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

/** Horario de arranque para un negocio que todavía no configura el suyo. */
const DEFAULT_HOURS: OpeningDay[] = DAYS.map((_, i) => ({ closed: i === 6, open: '09:00', close: '19:00' }));

/** Mensaje de un 422 de Laravel, o uno genérico si fue otro error. */
function errorText(err: { error?: { errors?: Record<string, string[]> } }, fallback: string): string {
  return err.error?.errors ? Object.values(err.error.errors).flat().join(' ') : fallback;
}

@Component({
  selector: 'app-mi-negocio',
  imports: [
    FormsModule,
    DatePipe,
    IonHeader,
    IonToolbar,
    IonButtons,
    IonMenuButton,
    IonTitle,
    IonContent,
    IonList,
    IonItem,
    IonInput,
    IonLabel,
    IonToggle,
    IonButton,
    IonIcon,
    IonText,
  ],
  templateUrl: './mi-negocio.html',
  styleUrl: './mi-negocio.scss',
})
export class MiNegocio implements OnInit {
  private auth = inject(Auth);
  private businessApi = inject(Businesses);
  private servicesApi = inject(Services);
  private promotionsApi = inject(Promotions);

  protected readonly days = DAYS;

  readonly name = signal('');
  readonly color = signal('#2563eb');
  readonly address = signal('');
  readonly phone = signal('');
  readonly rfc = signal('');
  readonly hours = signal<OpeningDay[]>(DEFAULT_HOURS);
  readonly logoUrl = signal<string | null>(null);
  readonly logoSrc = computed(() => (this.logoUrl() ? API_URL + this.logoUrl() : null));
  readonly saving = signal(false);
  readonly saved = signal(false);
  readonly errorMessage = signal<string | null>(null);
  /** Los botones y el menú llevan texto blanco sobre este color: si es muy claro, no se lee. */
  readonly colorTooLight = computed(() => contrastWithWhite(this.color()) < 3);

  /** La liga que el negocio comparte con sus clientes: abre la APP del cliente con su marca. */
  readonly clientAppLink = computed(() => {
    const id = this.auth.user()?.business?.id;
    return id ? `${CLIENT_APP_URL}/n/${id}` : null;
  });
  readonly linkCopied = signal(false);

  // Promociones (fase 6): llegan como notificación a los celulares con avisos activados.
  readonly promoTitle = signal('');
  readonly promoBody = signal('');
  readonly promotions = signal<Promotion[]>([]);
  readonly subscribers = signal(0);
  readonly sendingPromo = signal(false);
  readonly promoSent = signal<string | null>(null);
  readonly promoError = signal<string | null>(null);

  readonly services = signal<Service[]>([]);
  readonly editingServiceId = signal<number | null>(null);
  readonly serviceName = signal('');
  readonly servicePrice = signal<number | null>(null);
  readonly serviceDuration = signal<number | null>(30);
  readonly serviceError = signal<string | null>(null);

  copyClientAppLink(): void {
    const link = this.clientAppLink();
    if (!link) return;
    // Sin HTTPS (ej. entrando por la IP de la red) no hay portapapeles: la liga se ve y se copia a mano.
    navigator.clipboard?.writeText(link).then(
      () => {
        this.linkCopied.set(true);
        setTimeout(() => this.linkCopied.set(false), 2000);
      },
      () => {},
    );
  }

  sendPromotion(): void {
    const title = this.promoTitle().trim();
    const body = this.promoBody().trim();
    if (!title || !body) {
      this.promoError.set('Escribe el título y el mensaje de la promoción.');
      return;
    }

    this.sendingPromo.set(true);
    this.promoError.set(null);
    this.promoSent.set(null);
    this.promotionsApi.send({ title, body }).subscribe({
      next: (promotion) => {
        this.sendingPromo.set(false);
        this.promoTitle.set('');
        this.promoBody.set('');
        this.promoSent.set(`✓ Enviada: llegó a ${promotion.sent_count} ${promotion.sent_count === 1 ? 'celular' : 'celulares'}.`);
        this.loadPromotions();
      },
      error: (err) => {
        this.sendingPromo.set(false);
        this.promoError.set(errorText(err, 'No se pudo enviar la promoción.'));
      },
    });
  }

  private loadPromotions(): void {
    this.promotionsApi.overview().subscribe(({ subscribers, promotions }) => {
      this.subscribers.set(subscribers);
      this.promotions.set(promotions);
    });
  }

  ngOnInit(): void {
    this.loadPromotions();
    const stored = this.auth.user()?.business;
    if (stored) this.fill(stored);
    this.auth.refreshUser().subscribe((user) => {
      if (user.business) this.fill(user.business);
    });
    this.loadServices();
  }

  setDay(index: number, patch: Partial<OpeningDay>): void {
    this.hours.update((list) => list.map((day, i) => (i === index ? { ...day, ...patch } : day)));
  }

  save(): void {
    if (!this.name().trim()) {
      this.errorMessage.set('Escribe el nombre del negocio.');
      return;
    }
    if (this.colorTooLight()) {
      this.errorMessage.set('Ese color es muy claro: el texto blanco no se leería. Elige uno más oscuro.');
      return;
    }

    this.saving.set(true);
    this.saved.set(false);
    this.errorMessage.set(null);

    this.businessApi
      .update({
        name: this.name().trim(),
        primary_color: this.color(),
        address: this.address().trim() || null,
        phone: this.phone().trim() || null,
        rfc: this.rfc().trim() || null,
        opening_hours: this.hours(),
      })
      .subscribe({
        next: (business) => {
          this.saving.set(false);
          this.saved.set(true);
          this.auth.setBusiness(business);
        },
        error: (err) => {
          this.saving.set(false);
          this.errorMessage.set(errorText(err, 'No se pudieron guardar los cambios.'));
        },
      });
  }

  onLogoSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;

    this.errorMessage.set(null);
    this.businessApi.uploadLogo(file).subscribe({
      next: (business) => {
        this.logoUrl.set(business.logo_url);
        this.auth.setBusiness(business);
      },
      error: () => this.errorMessage.set('El logo debe ser una imagen JPG, PNG o WEBP de máximo 2 MB.'),
    });
  }

  editService(service: Service): void {
    this.editingServiceId.set(service.id);
    this.serviceName.set(service.name);
    this.servicePrice.set(Number(service.price));
    this.serviceDuration.set(service.duration_minutes);
    this.serviceError.set(null);
  }

  newService(): void {
    this.editingServiceId.set(null);
    this.serviceName.set('');
    this.servicePrice.set(null);
    this.serviceDuration.set(30);
    this.serviceError.set(null);
  }

  saveService(): void {
    const name = this.serviceName().trim();
    const price = this.servicePrice();
    const duration = this.serviceDuration();
    if (!name || price === null || duration === null) {
      this.serviceError.set('Completa nombre, precio y duración.');
      return;
    }

    const payload = { name, price, duration_minutes: duration };
    const id = this.editingServiceId();
    const request = id ? this.servicesApi.update(id, payload) : this.servicesApi.create(payload);

    request.subscribe({
      next: () => {
        this.newService();
        this.loadServices();
      },
      error: (err) => this.serviceError.set(errorText(err, 'No se pudo guardar el servicio.')),
    });
  }

  removeService(service: Service): void {
    this.servicesApi.delete(service.id).subscribe(() => {
      if (this.editingServiceId() === service.id) this.newService();
      this.loadServices();
    });
  }

  private fill(business: Business): void {
    this.name.set(business.name);
    this.color.set(business.primary_color);
    this.address.set(business.address ?? '');
    this.phone.set(business.phone ?? '');
    this.rfc.set(business.rfc ?? '');
    this.hours.set(business.opening_hours ?? DEFAULT_HOURS);
    this.logoUrl.set(business.logo_url);
  }

  private loadServices(): void {
    this.servicesApi.list().subscribe((list) => this.services.set(list));
  }
}
