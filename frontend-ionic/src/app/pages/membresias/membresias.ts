import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import {
  IonButton,
  IonButtons,
  IonContent,
  IonHeader,
  IonInput,
  IonItem,
  IonLabel,
  IonList,
  IonMenuButton,
  IonSelect,
  IonSelectOption,
  IonText,
  IonTitle,
  IonToolbar,
} from '@ionic/angular';
import { Memberships } from '../../services/memberships';
import { Customers } from '../../services/customers';
import { Customer } from '../../models/customer';
import { PaymentMethod } from '../../models/sale';
import { Membership, MembershipPlan, membershipStatusLabel } from '../../models/membership';

/** Mensaje de un 422 de Laravel, o uno genérico si fue otro error. */
function errorText(err: { error?: { errors?: Record<string, string[]> } }, fallback: string): string {
  return err.error?.errors ? Object.values(err.error.errors).flat().join(' ') : fallback;
}

@Component({
  selector: 'app-membresias',
  imports: [
    FormsModule,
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
    IonSelect,
    IonSelectOption,
    IonButton,
    IonText,
  ],
  templateUrl: './membresias.html',
  styleUrl: './membresias.scss',
})
export class Membresias implements OnInit {
  private api = inject(Memberships);
  private customersApi = inject(Customers);

  protected readonly statusLabel = membershipStatusLabel;

  readonly memberships = signal<Membership[]>([]);
  readonly customers = signal<Customer[]>([]);
  readonly plans = signal<MembershipPlan[]>([]);

  // Asignar o renovar
  readonly customerId = signal<number | null>(null);
  readonly planId = signal<number | null>(null);
  readonly paymentMethod = signal<PaymentMethod>('efectivo');
  readonly assigning = signal(false);
  readonly assignError = signal<string | null>(null);
  readonly assignedHint = signal<string | null>(null);

  // Planes
  readonly editingPlanId = signal<number | null>(null);
  readonly planName = signal('');
  readonly planPrice = signal<number | null>(null);
  readonly planDays = signal<number | null>(30);
  readonly planDiscount = signal<number | null>(10);
  readonly planError = signal<string | null>(null);

  ngOnInit(): void {
    this.loadMemberships();
    this.loadPlans();
    this.customersApi.search().subscribe((list) => this.customers.set(list));
  }

  /** «Renovar» solo llena el formulario: el cobro se confirma con el botón, para no cobrar por error. */
  renew(membership: Membership): void {
    this.customerId.set(membership.customer_id);
    this.planId.set(membership.membership_plan_id);
    this.assignError.set(null);
    this.assignedHint.set(null);
  }

  assign(): void {
    const customerId = this.customerId();
    const planId = this.planId();
    if (!customerId || !planId) {
      this.assignError.set('Elige el cliente y el plan.');
      return;
    }

    this.assigning.set(true);
    this.assignError.set(null);
    this.assignedHint.set(null);

    this.api
      .assign({ customer_id: customerId, membership_plan_id: planId, payment_method: this.paymentMethod() })
      .subscribe({
        next: (membership) => {
          this.assigning.set(false);
          this.assignedHint.set(
            `✓ ${membership.customer?.name}: vigente del ${membership.starts_on} al ${membership.ends_on}`,
          );
          this.customerId.set(null);
          this.planId.set(null);
          this.loadMemberships();
        },
        error: (err) => {
          this.assigning.set(false);
          this.assignError.set(errorText(err, 'No se pudo asignar la membresía.'));
        },
      });
  }

  editPlan(plan: MembershipPlan): void {
    this.editingPlanId.set(plan.id);
    this.planName.set(plan.name);
    this.planPrice.set(Number(plan.price));
    this.planDays.set(plan.duration_days);
    this.planDiscount.set(Number(plan.discount_percent));
    this.planError.set(null);
  }

  newPlan(): void {
    this.editingPlanId.set(null);
    this.planName.set('');
    this.planPrice.set(null);
    this.planDays.set(30);
    this.planDiscount.set(10);
    this.planError.set(null);
  }

  savePlan(): void {
    const name = this.planName().trim();
    const price = this.planPrice();
    const days = this.planDays();
    const discount = this.planDiscount();
    if (!name || price === null || days === null || discount === null) {
      this.planError.set('Completa nombre, precio, vigencia y descuento.');
      return;
    }

    const payload = { name, price, duration_days: days, discount_percent: discount };
    const id = this.editingPlanId();
    const request = id ? this.api.updatePlan(id, payload) : this.api.createPlan(payload);

    request.subscribe({
      next: () => {
        this.newPlan();
        this.loadPlans();
      },
      error: (err) => this.planError.set(errorText(err, 'No se pudo guardar el plan.')),
    });
  }

  removePlan(plan: MembershipPlan): void {
    this.api.deletePlan(plan.id).subscribe(() => {
      if (this.editingPlanId() === plan.id) this.newPlan();
      this.loadPlans();
    });
  }

  private loadMemberships(): void {
    this.api.list().subscribe((list) => this.memberships.set(list));
  }

  private loadPlans(): void {
    this.api.plans().subscribe((list) => this.plans.set(list));
  }
}
