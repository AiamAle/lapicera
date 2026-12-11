import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { ReactiveFormsModule, FormBuilder, Validators } from '@angular/forms';
import {
  IonBadge,
  IonButton,
  IonContent,
  IonHeader,
  IonInput,
  IonItem,
  IonLabel,
  IonList,
  IonSearchbar,
  IonText,
  IonTitle,
  IonToolbar,
  IonButtons,
  IonMenuButton,
} from '@ionic/angular';
import { Customers } from '../../services/customers';
import { Customer, CustomerPayload, LoyaltyBalance } from '../../models/customer';

@Component({
  selector: 'app-clientes',
  imports: [
    ReactiveFormsModule,
    IonHeader,
    IonToolbar,
    IonTitle,
    IonContent,
    IonSearchbar,
    IonList,
    IonItem,
    IonLabel,
    IonBadge,
    IonInput,
    IonButton,
    IonText,
    IonButtons,
    IonMenuButton,
  ],
  templateUrl: './clientes.html',
  styleUrl: './clientes.scss',
})
export class Clientes implements OnInit {
  private fb = inject(FormBuilder);
  private customersApi = inject(Customers);

  readonly allCustomers = signal<Customer[]>([]);
  readonly filterTerm = signal('');
  readonly editingId = signal<number | null>(null);
  readonly balance = signal<LoyaltyBalance | null>(null);
  readonly loadingBalance = signal(false);
  readonly saving = signal(false);
  readonly errorMessage = signal<string | null>(null);

  readonly filteredCustomers = computed(() => {
    const term = this.filterTerm().toLowerCase();
    return !term
      ? this.allCustomers()
      : this.allCustomers().filter(
          (c) => c.name.toLowerCase().includes(term) || c.customer_number.toLowerCase().includes(term),
        );
  });

  readonly form = this.fb.group({
    name: ['', Validators.required],
    phone: [''],
    /** Contraseña para que entre a la APP del cliente con su teléfono (opcional). */
    appPassword: [''],
  });

  readonly editing = computed(() => this.allCustomers().find((c) => c.id === this.editingId()) ?? null);

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.customersApi.search().subscribe((c) => this.allCustomers.set(c));
  }

  selectCustomer(customer: Customer): void {
    this.editingId.set(customer.id);
    this.errorMessage.set(null);
    this.form.setValue({ name: customer.name, phone: customer.phone ?? '', appPassword: '' });

    this.loadingBalance.set(true);
    this.customersApi.balance(customer.id).subscribe((b) => {
      this.balance.set(b);
      this.loadingBalance.set(false);
    });
  }

  newCustomer(): void {
    this.editingId.set(null);
    this.errorMessage.set(null);
    this.balance.set(null);
    this.form.reset({ name: '', phone: '', appPassword: '' });
  }

  save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    const raw = this.form.getRawValue();
    const payload: CustomerPayload = {
      name: raw.name!,
      phone: raw.phone || null,
      ...(raw.appPassword ? { password: raw.appPassword } : {}),
    };
    const id = this.editingId();

    this.saving.set(true);
    this.errorMessage.set(null);

    const request = id ? this.customersApi.update(id, payload) : this.customersApi.create(payload);

    request.subscribe({
      next: () => {
        this.saving.set(false);
        this.load();
        this.newCustomer();
      },
      error: (err) => {
        this.saving.set(false);
        this.errorMessage.set(
          err.error?.errors
            ? Object.values(err.error.errors).flat().join(' ')
            : 'No se pudo guardar el cliente.',
        );
      },
    });
  }

  deactivate(id: number): void {
    this.customersApi.deactivate(id).subscribe(() => {
      this.load();
      this.newCustomer();
    });
  }
}
