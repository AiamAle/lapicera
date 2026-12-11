import { AfterViewInit, Component, OnInit, ViewChild, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Subject, debounceTime, of, switchMap } from 'rxjs';
import {
  IonBadge,
  IonButton,
  IonButtons,
  IonCheckbox,
  IonChip,
  IonContent,
  IonFooter,
  IonHeader,
  IonIcon,
  IonInput,
  IonItem,
  IonLabel,
  IonList,
  IonModal,
  IonNote,
  IonRange,
  IonSearchbar,
  IonSegment,
  IonSegmentButton,
  IonThumbnail,
  IonTitle,
  IonToolbar,
  IonMenuButton,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import {
  addCircleOutline,
  addOutline,
  closeCircleOutline,
  closeOutline,
  pauseCircleOutline,
  removeCircleOutline,
} from 'ionicons/icons';
import { Products } from '../../services/products';
import { Sales } from '../../services/sales';
import { Customers } from '../../services/customers';
import { HeldSales } from '../../services/held-sales';
import { Product, productPhotoUrl } from '../../models/product';
import { CartLine, PaymentMethod, Sale } from '../../models/sale';
import { Customer, LoyaltyBalance } from '../../models/customer';
import { Ticket } from '../../shared/ticket/ticket';

addIcons({
  'add-outline': addOutline,
  'add-circle-outline': addCircleOutline,
  'remove-circle-outline': removeCircleOutline,
  'close-circle-outline': closeCircleOutline,
  'close-outline': closeOutline,
  'pause-circle-outline': pauseCircleOutline,
});

@Component({
  selector: 'app-pos',
  imports: [
    FormsModule,
    RouterLink,
    Ticket,
    IonHeader,
    IonToolbar,
    IonTitle,
    IonButtons,
    IonButton,
    IonBadge,
    IonContent,
    IonSearchbar,
    IonList,
    IonItem,
    IonThumbnail,
    IonLabel,
    IonNote,
    IonIcon,
    IonChip,
    IonCheckbox,
    IonInput,
    IonRange,
    IonSegment,
    IonSegmentButton,
    IonModal,
    IonFooter,
    IonMenuButton,
  ],
  templateUrl: './pos.html',
  styleUrl: './pos.scss',
})
export class Pos implements OnInit, AfterViewInit {
  @ViewChild(IonSearchbar) private searchbarRef?: IonSearchbar;

  private products = inject(Products);
  private sales = inject(Sales);
  private customersApi = inject(Customers);
  private heldSalesApi = inject(HeldSales);

  readonly searchTerm = signal('');
  readonly searchResults = signal<Product[]>([]);
  readonly cart = signal<CartLine[]>([]);
  readonly paymentMethod = signal<PaymentMethod>('efectivo');
  readonly amountReceived = signal<number | null>(null);
  readonly submitting = signal(false);
  readonly errorMessage = signal<string | null>(null);
  readonly completedSale = signal<Sale | null>(null);
  protected readonly photoUrl = productPhotoUrl;

  // --- Cliente frecuente / promoción ---
  readonly customerSearchTerm = signal('');
  readonly customerResults = signal<Customer[]>([]);
  readonly selectedCustomer = signal<Customer | null>(null);
  readonly loyaltyBalance = signal<LoyaltyBalance | null>(null);
  readonly applyLoyaltyDiscount = signal(false);

  // --- Ventas suspendidas ---
  readonly heldSalesCount = signal(0);
  readonly showSuspendForm = signal(false);
  readonly suspendReferenceName = signal('');
  readonly suspendNote = signal('');
  readonly suspending = signal(false);

  readonly subtotal = computed(() =>
    round2(this.cart().reduce((sum, l) => sum + l.unitPrice * l.quantity, 0)),
  );

  /**
   * Vista previa nada más — el backend siempre recalcula el IVA real. El
   * precio de venta ya trae el IVA incluido (no se cobra aparte), así que
   * esto NO se suma al total: solo desglosa cuánto de "subtotal" ya es
   * impuesto, para que el cajero lo vea antes de cobrar.
   */
  readonly taxPreview = computed(() =>
    round2(this.cart().reduce((sum, l) => sum + lineTax(l.unitPrice * l.quantity, l.taxRate), 0)),
  );

  /** Descuento del plan de membresía del cliente elegido (0 si no tiene una vigente). */
  readonly membershipDiscount = computed(() => Number(this.loyaltyBalance()?.membership?.plan?.discount_percent ?? 0));

  /** Vista previa nada más — el backend siempre recalcula el descuento real. */
  readonly discountPreview = computed(() => {
    if (!this.applyLoyaltyDiscount() || !this.loyaltyBalance()) return 0;
    return round2(Math.min(this.loyaltyBalance()!.available, this.subtotal()));
  });

  /**
   * Vista previa nada más — el backend siempre recalcula el descuento real.
   * A pedido: reemplaza el descuento fijo por mayoreo (5%/12% según
   * cantidad) — ahora el cajero decide, producto por producto, con la
   * barra deslizable de 0-100% que sale debajo de cada línea del carrito.
   */
  readonly productDiscountPreview = computed(() =>
    round2(
      this.cart().reduce((sum, l) => sum + lineDiscount(l.unitPrice * l.quantity, l.discountPercent), 0),
    ),
  );

  readonly total = computed(() =>
    round2(this.subtotal() - this.discountPreview() - this.productDiscountPreview()),
  );

  readonly change = computed(() => {
    const received = this.amountReceived();
    if (this.paymentMethod() !== 'efectivo' || received == null) return null;
    return round2(received - this.total());
  });

  private searchInput$ = new Subject<string>();
  private customerInput$ = new Subject<string>();

  constructor() {
    // Sin distinctUntilChanged a propósito: parecía redundante encima de
    // debounceTime, pero cuando se vuelve a buscar EXACTAMENTE lo mismo que
    // la última búsqueda que sí llegó a pasar (ej. mismo producto dos
    // veces, o el mismo cliente en otra venta) lo filtraba por "no cambió"
    // y la lista de resultados se quedaba vacía para siempre — un bug real,
    // no nada más un caso raro de prueba.
    this.searchInput$
      .pipe(
        debounceTime(250),
        switchMap((term) => (term.trim().length > 0 ? this.products.search(term) : of([]))),
      )
      .subscribe((results) => this.searchResults.set(results));

    this.customerInput$
      .pipe(
        debounceTime(250),
        switchMap((term) => (term.trim().length > 0 ? this.customersApi.search(term) : of([]))),
      )
      .subscribe((results) => this.customerResults.set(results));
  }

  ngOnInit(): void {
    this.refreshHeldSalesCount();

    const pending = this.heldSalesApi.consumePendingRecovery();
    if (!pending) return;

    // Un solo request para todos los productos del carrito recuperado (no
    // se confía en el precio/stock que traía guardada la venta suspendida —
    // pudieron cambiar mientras estuvo apartada). Antes era un GET por
    // producto en paralelo (forkJoin): con carritos grandes eso saturaba al
    // navegador/servidor, y bastaba que UNO fallara (ej. un producto ya
    // borrado) para que forkJoin cancelara TODO y el carrito llegara vacío.
    this.products.getMany(pending.items.map((i) => i.product_id)).subscribe({
      next: (freshProducts) => {
        const byId = new Map(freshProducts.map((p) => [p.id, p]));
        const lines: CartLine[] = [];

        for (const item of pending.items) {
          const p = byId.get(item.product_id);
          if (!p) continue;
          lines.push({
            productId: p.id,
            name: p.name,
            unitPrice: Number(p.sale_price),
            quantity: item.quantity,
            stock: p.stock,
            taxRate: Number(p.tax_rate),
            discountPercent: 0,
          });
        }

        this.cart.set(lines);
        if (lines.length < pending.items.length) {
          this.errorMessage.set('Algunos productos de la venta suspendida ya no existen.');
        }
      },
      error: () => {
        this.errorMessage.set('No se pudo recuperar la venta suspendida.');
      },
    });
  }

  private refreshHeldSalesCount(): void {
    this.heldSalesApi.list().subscribe((list) => this.heldSalesCount.set(list.length));
  }

  ngAfterViewInit(): void {
    // ion-searchbar necesita que su <input> interno termine de montarse
    // (pasa un instante después del ciclo de vida de Angular) — llamar
    // setFocus() de inmediato aquí no hace nada la primera vez.
    setTimeout(() => this.searchbarRef?.setFocus(), 300);
  }

  /**
   * A pedido (bug delicado): si el foco queda parado en el "+"/"-" de una
   * línea del carrito y luego se escanea otro producto, el Enter final del
   * lector "aprieta" ese botón en vez de escribir en el buscador — eso fue
   * lo que aumentaba la cantidad del producto ANTERIOR en vez de agregar
   * el nuevo. Aquí, cada vez que el foco cae en uno de esos ion-button, se
   * regresa solo al buscador un instante después.
   *
   * OJO: este listener está en el <ion-list> de líneas del carrito (ver
   * pos.html), NO en todo el componente. Antes era un @HostListener al
   * nivel de toda la página, así que CUALQUIER ion-button o ion-item —
   * incluyendo "Cobrar Venta" y "Suspender" — le devolvía el foco al
   * buscador nada más tocarlo, dando la sensación de que el botón "no
   * hacía nada". Reducido a solo los botones "+"/"-" de cada línea, que
   * es el único caso real del bug original.
   */
  onFocusIn(event: FocusEvent): void {
    if ((event.target as HTMLElement)?.tagName === 'ION-BUTTON') {
      setTimeout(() => this.searchbarRef?.setFocus(), 0);
    }
  }

  onSearchInput(value: string): void {
    this.searchTerm.set(value);
    this.searchInput$.next(value);
  }

  /**
   * Enter = comportamiento de lector de código de barras: el escáner
   * "teclea" el código completo y manda Enter. Buscamos coincidencia
   * exacta primero; si no hay, dejamos los resultados de texto visibles
   * para que el cajero elija manualmente.
   */
  onSearchEnter(): void {
    const term = this.searchTerm().trim();
    if (!term) return;

    this.products.findByBarcode(term).subscribe({
      next: (product) => this.addToCart(product),
      error: () => {
        // No es un código de barras exacto — probablemente búsqueda por nombre.
        // Los resultados del debounce ya deberían estar visibles.
      },
    });
  }

  /**
   * Se llama tanto al escanear (onSearchEnter) como al picarle "+" a un
   * resultado de texto — por eso el buscador se limpia aquí, una sola vez,
   * en lugar de en cada quien llama a esto. Solo se limpia si el producto
   * de verdad se agregó: si está agotado no se toca, para que el cajero
   * siga viendo qué fue lo que buscó.
   */
  addToCart(product: Product): void {
    this.errorMessage.set(null);
    const existing = this.cart().find((l) => l.productId === product.id);

    if (existing) {
      this.setQuantity(product.id, existing.quantity + 1);
      this.clearSearch();
      return;
    }

    if (product.stock < 1) {
      this.errorMessage.set(`"${product.name}" está agotado.`);
      return;
    }

    this.cart.update((lines) => [
      ...lines,
      {
        productId: product.id,
        name: product.name,
        unitPrice: Number(product.sale_price),
        quantity: 1,
        stock: product.stock,
        taxRate: Number(product.tax_rate),
        discountPercent: this.membershipDiscount(),
      },
    ]);
    this.clearSearch();
  }

  private clearSearch(): void {
    this.searchTerm.set('');
    this.searchResults.set([]);
  }

  /**
   * A pedido: además de los botones +/-, la cantidad se puede escribir a
   * mano (ej. vender 100 piezas sin clicar el botón 100 veces). Se limita
   * al stock disponible igual que ya hacía el botón "+" (que se
   * deshabilita en el límite) — aquí hay que checarlo a mano porque
   * escribir un número no pasa por ese botón.
   */
  setQuantity(productId: number, quantity: number): void {
    this.cart.update((lines) =>
      lines
        .map((l) => (l.productId === productId ? { ...l, quantity: Math.min(Math.floor(quantity) || 0, l.stock) } : l))
        .filter((l) => l.quantity > 0),
    );
  }

  /** A pedido: descuento de 0-100% por producto, con la barra deslizable debajo de cada línea del carrito. */
  setDiscount(productId: number, percent: number): void {
    const clamped = Math.min(100, Math.max(0, Math.round(percent) || 0));
    this.cart.update((lines) =>
      lines.map((l) => (l.productId === productId ? { ...l, discountPercent: clamped } : l)),
    );
  }

  removeLine(productId: number): void {
    this.cart.update((lines) => lines.filter((l) => l.productId !== productId));
  }

  selectPaymentMethod(method: PaymentMethod): void {
    this.paymentMethod.set(method);
    if (method !== 'efectivo') {
      this.amountReceived.set(null);
    }
  }

  // --- Cliente frecuente ---

  onCustomerSearchInput(value: string): void {
    this.customerSearchTerm.set(value);
    this.customerInput$.next(value);
  }

  selectCustomer(customer: Customer): void {
    this.selectedCustomer.set(customer);
    this.customerSearchTerm.set('');
    this.customerResults.set([]);
    this.customersApi.balance(customer.id).subscribe((balance) => {
      this.loyaltyBalance.set(balance);
      // La membresía se aplica sola a todo el carrito; el cajero todavía puede mover la barra de cada producto.
      const percent = this.membershipDiscount();
      if (percent > 0) this.cart.update((lines) => lines.map((l) => ({ ...l, discountPercent: percent })));
    });
  }

  clearCustomer(): void {
    // Sin cliente ya no aplica su membresía: se quita de las líneas que la traían.
    const percent = this.membershipDiscount();
    if (percent > 0) {
      this.cart.update((lines) => lines.map((l) => (l.discountPercent === percent ? { ...l, discountPercent: 0 } : l)));
    }
    this.selectedCustomer.set(null);
    this.loyaltyBalance.set(null);
    this.applyLoyaltyDiscount.set(false);
  }

  // --- Ventas suspendidas ---

  openSuspendForm(): void {
    if (this.cart().length === 0) return;
    this.suspendReferenceName.set(this.selectedCustomer()?.name ?? '');
    this.showSuspendForm.set(true);
  }

  cancelSuspendForm(): void {
    this.showSuspendForm.set(false);
  }

  confirmSuspend(): void {
    const referenceName = this.suspendReferenceName().trim();
    if (!referenceName) return;

    this.suspending.set(true);
    this.heldSalesApi
      .create({
        reference_name: referenceName,
        note: this.suspendNote().trim() || null,
        items: this.cart().map((l) => ({ product_id: l.productId, quantity: l.quantity })),
      })
      .subscribe({
        next: () => {
          this.suspending.set(false);
          this.showSuspendForm.set(false);
          this.resetCart();
          this.refreshHeldSalesCount();
        },
        error: () => {
          this.suspending.set(false);
          this.errorMessage.set('No se pudo suspender la venta.');
        },
      });
  }

  // --- Cobro ---

  checkout(): void {
    this.errorMessage.set(null);

    if (this.cart().length === 0) {
      this.errorMessage.set('Agrega al menos un producto.');
      return;
    }

    if (this.paymentMethod() === 'efectivo') {
      const received = this.amountReceived();
      if (received == null || received < this.total()) {
        this.errorMessage.set('El dinero recibido debe cubrir el total.');
        return;
      }
    }

    this.submitting.set(true);

    this.sales
      .create({
        items: this.cart().map((l) => ({
          product_id: l.productId,
          quantity: l.quantity,
          discount_percent: l.discountPercent,
        })),
        payment_method: this.paymentMethod(),
        amount_received: this.paymentMethod() === 'efectivo' ? this.amountReceived()! : undefined,
        customer_id: this.selectedCustomer()?.id,
        apply_loyalty_discount: this.applyLoyaltyDiscount(),
      })
      .subscribe({
        next: (sale) => {
          this.submitting.set(false);
          this.completedSale.set(sale);
          this.resetCart();
        },
        error: (err) => {
          this.submitting.set(false);
          this.errorMessage.set(
            err.error?.errors
              ? Object.values(err.error.errors).flat().join(' ')
              : 'No se pudo cobrar la venta. Intenta de nuevo.',
          );
        },
      });
  }

  newSale(): void {
    this.completedSale.set(null);
  }

  private resetCart(): void {
    this.cart.set([]);
    this.searchTerm.set('');
    this.searchResults.set([]);
    this.paymentMethod.set('efectivo');
    this.amountReceived.set(null);
    this.clearCustomer();
  }
}

function round2(value: number): number {
  return Math.round(value * 100) / 100;
}

/** Mismo cálculo que el backend (SaleController::store): IVA ya incluido en el precio, se desglosa hacia atrás. */
function lineTax(lineTotal: number, taxRate: number): number {
  return taxRate > 0 ? round2(lineTotal - lineTotal / (1 + taxRate)) : 0;
}

/** Mismo cálculo que el backend (SaleController::store): descuento por producto, 0-100% elegido en el carrito. */
function lineDiscount(lineTotal: number, discountPercent: number): number {
  return round2((lineTotal * discountPercent) / 100);
}
