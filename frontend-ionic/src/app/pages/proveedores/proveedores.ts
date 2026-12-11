import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { ReactiveFormsModule, FormBuilder, Validators } from '@angular/forms';
import { FormsModule } from '@angular/forms';
import {
  IonButton,
  IonCheckbox,
  IonContent,
  IonHeader,
  IonIcon,
  IonInput,
  IonItem,
  IonLabel,
  IonList,
  IonSegment,
  IonSegmentButton,
  IonSelect,
  IonSelectOption,
  IonText,
  IonTitle,
  IonToolbar,
  IonButtons,
  IonMenuButton,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import { closeCircleOutline, trashOutline } from 'ionicons/icons';
import { Suppliers } from '../../services/suppliers';
import { Purchases } from '../../services/purchases';
import { Products } from '../../services/products';
import { Reports } from '../../services/reports';
import { Supplier, SupplierPayload } from '../../models/supplier';
import { Product } from '../../models/product';
import { SupplierPurchaseReport } from '../../models/purchase';

addIcons({
  'trash-outline': trashOutline,
  'close-circle-outline': closeCircleOutline,
});

type Tab = 'proveedores' | 'compra' | 'reporte';

interface PurchaseLine {
  productId: number;
  name: string;
  taxRate: number;
  quantity: number;
  unitCost: number;
  // Conceptos estilo CFDI (a pedido, ver imagen de factura del dueño) —
  // "clave del producto y/o servicio" = clave SAT.
  claveSat: string;
  identificacion: string;
  claveUnidad: string;
  unidad: string;
  discount: number;
  isTaxObject: boolean;
}

const MONTHS = [
  'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
  'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
];

@Component({
  selector: 'app-proveedores',
  imports: [
    ReactiveFormsModule,
    FormsModule,
    IonHeader,
    IonToolbar,
    IonTitle,
    IonSegment,
    IonSegmentButton,
    IonLabel,
    IonContent,
    IonList,
    IonItem,
    IonInput,
    IonSelect,
    IonSelectOption,
    IonCheckbox,
    IonButton,
    IonIcon,
    IonText,
    IonButtons,
    IonMenuButton,
  ],
  templateUrl: './proveedores.html',
  styleUrl: './proveedores.scss',
})
export class Proveedores implements OnInit {
  private fb = inject(FormBuilder);
  private suppliersApi = inject(Suppliers);
  private purchasesApi = inject(Purchases);
  private productsApi = inject(Products);
  private reportsApi = inject(Reports);

  readonly months = MONTHS;
  readonly activeTab = signal<Tab>('proveedores');

  // --- Proveedores ---
  readonly suppliers = signal<Supplier[]>([]);
  readonly editingSupplierId = signal<number | null>(null);
  readonly savingSupplier = signal(false);
  readonly supplierError = signal<string | null>(null);
  readonly supplierForm = this.fb.group({
    name: ['', Validators.required],
    contact_name: [''],
    phone: [''],
    email: [''],
    clave_sat: [''],
  });

  // --- Registrar compra ---
  readonly allProducts = signal<Product[]>([]);
  readonly purchaseSupplierId = signal<number | null>(null);
  readonly purchaseDate = signal<string>(new Date().toISOString().slice(0, 10));
  readonly purchaseNotes = signal('');
  readonly purchaseLines = signal<PurchaseLine[]>([]);
  readonly productToAdd = signal<number | null>(null);
  readonly quantityToAdd = signal(1);
  readonly unitCostToAdd = signal(0);
  // Conceptos estilo CFDI del concepto que se está por agregar — ver
  // PurchaseLine arriba. claveUnidad/unidad/isTaxObject NO se reinician al
  // agregar una línea (ver addPurchaseLine): casi siempre es "Pieza"/"H87"/
  // sí-objeto también para el siguiente producto.
  readonly claveSatToAdd = signal('');
  readonly identificacionToAdd = signal('');
  readonly claveUnidadToAdd = signal('H87');
  readonly unidadToAdd = signal('Pieza');
  readonly discountToAdd = signal(0);
  readonly isTaxObjectToAdd = signal(true);
  readonly savingPurchase = signal(false);
  readonly purchaseError = signal<string | null>(null);
  readonly purchaseSuccessMsg = signal<string | null>(null);

  readonly purchaseSubtotal16 = computed(() =>
    round2(
      this.purchaseLines()
        .filter((l) => l.taxRate > 0)
        .reduce((sum, l) => sum + l.quantity * l.unitCost - l.discount, 0),
    ),
  );
  readonly purchaseSubtotal0 = computed(() =>
    round2(
      this.purchaseLines()
        .filter((l) => l.taxRate === 0)
        .reduce((sum, l) => sum + l.quantity * l.unitCost - l.discount, 0),
    ),
  );
  readonly purchaseTotal = computed(() => round2(this.purchaseSubtotal16() + this.purchaseSubtotal0()));

  // --- Reporte ---
  readonly reportYear = signal(new Date().getFullYear());
  readonly reportMonth = signal<number | null>(null);
  readonly reportRows = signal<SupplierPurchaseReport[]>([]);
  readonly loadingReport = signal(false);

  readonly reportGrandTotal = computed(() =>
    round2(this.reportRows().reduce((sum, r) => sum + Number(r.total), 0)),
  );

  ngOnInit(): void {
    this.loadSuppliers();
    this.productsApi.list().subscribe((p) => this.allProducts.set(p));
    this.runReport();
  }

  setTab(tab: Tab): void {
    this.activeTab.set(tab);
  }

  // --- Proveedores CRUD ---

  loadSuppliers(): void {
    this.suppliersApi.list().subscribe((s) => this.suppliers.set(s));
  }

  selectSupplier(supplier: Supplier): void {
    this.editingSupplierId.set(supplier.id);
    this.supplierError.set(null);
    this.supplierForm.setValue({
      name: supplier.name,
      contact_name: supplier.contact_name ?? '',
      phone: supplier.phone ?? '',
      email: supplier.email ?? '',
      clave_sat: supplier.clave_sat ?? '',
    });
  }

  newSupplier(): void {
    this.editingSupplierId.set(null);
    this.supplierError.set(null);
    this.supplierForm.reset({ name: '', contact_name: '', phone: '', email: '', clave_sat: '' });
  }

  saveSupplier(): void {
    if (this.supplierForm.invalid) {
      this.supplierForm.markAllAsTouched();
      return;
    }

    const raw = this.supplierForm.getRawValue();
    const payload: SupplierPayload = {
      name: raw.name!,
      contact_name: raw.contact_name || null,
      phone: raw.phone || null,
      email: raw.email || null,
      clave_sat: raw.clave_sat || null,
    };
    const id = this.editingSupplierId();

    this.savingSupplier.set(true);
    this.supplierError.set(null);

    const request = id ? this.suppliersApi.update(id, payload) : this.suppliersApi.create(payload);
    request.subscribe({
      next: () => {
        this.savingSupplier.set(false);
        this.loadSuppliers();
        this.newSupplier();
      },
      error: (err) => {
        this.savingSupplier.set(false);
        this.supplierError.set(err.error?.message ?? 'No se pudo guardar el proveedor.');
      },
    });
  }

  deleteSupplier(id: number): void {
    this.suppliersApi.delete(id).subscribe({
      next: () => {
        this.loadSuppliers();
        this.newSupplier();
      },
      error: (err) => {
        this.supplierError.set(err.error?.message ?? 'No se pudo eliminar el proveedor.');
      },
    });
  }

  // --- Registrar compra ---

  addPurchaseLine(): void {
    this.purchaseError.set(null);
    const productId = this.productToAdd();
    const product = this.allProducts().find((p) => p.id === productId);
    const gross = this.quantityToAdd() * this.unitCostToAdd();
    if (!product || this.quantityToAdd() <= 0 || this.unitCostToAdd() < 0) return;
    if (this.discountToAdd() < 0 || this.discountToAdd() > gross) {
      this.purchaseError.set('El descuento no puede ser mayor al importe (cantidad × costo unitario).');
      return;
    }

    const existing = this.purchaseLines().find((l) => l.productId === product.id);
    if (existing) {
      // Igual que antes: si ya estaba, solo se suma la cantidad — los
      // conceptos CFDI de la línea existente no se tocan.
      this.purchaseLines.update((lines) =>
        lines.map((l) =>
          l.productId === product.id ? { ...l, quantity: l.quantity + this.quantityToAdd() } : l,
        ),
      );
    } else {
      this.purchaseLines.update((lines) => [
        ...lines,
        {
          productId: product.id,
          name: product.name,
          taxRate: Number(product.tax_rate),
          quantity: this.quantityToAdd(),
          unitCost: this.unitCostToAdd(),
          claveSat: this.claveSatToAdd().trim(),
          identificacion: this.identificacionToAdd().trim(),
          claveUnidad: this.claveUnidadToAdd().trim(),
          unidad: this.unidadToAdd().trim(),
          discount: this.discountToAdd(),
          isTaxObject: this.isTaxObjectToAdd(),
        },
      ]);
    }

    this.productToAdd.set(null);
    this.quantityToAdd.set(1);
    this.unitCostToAdd.set(0);
    this.claveSatToAdd.set('');
    this.identificacionToAdd.set('');
    this.discountToAdd.set(0);
  }

  removePurchaseLine(productId: number): void {
    this.purchaseLines.update((lines) => lines.filter((l) => l.productId !== productId));
  }

  savePurchase(): void {
    this.purchaseError.set(null);
    this.purchaseSuccessMsg.set(null);

    if (!this.purchaseSupplierId()) {
      this.purchaseError.set('Selecciona un proveedor.');
      return;
    }
    if (this.purchaseLines().length === 0) {
      this.purchaseError.set('Agrega al menos un producto.');
      return;
    }

    this.savingPurchase.set(true);

    this.purchasesApi
      .create({
        supplier_id: this.purchaseSupplierId()!,
        purchase_date: this.purchaseDate(),
        notes: this.purchaseNotes().trim() || null,
        items: this.purchaseLines().map((l) => ({
          product_id: l.productId,
          quantity: l.quantity,
          unit_cost: l.unitCost,
          clave_sat: l.claveSat || null,
          identificacion: l.identificacion || null,
          clave_unidad: l.claveUnidad || null,
          unidad: l.unidad || null,
          discount: l.discount,
          is_tax_object: l.isTaxObject,
        })),
      })
      .subscribe({
        next: () => {
          this.savingPurchase.set(false);
          this.purchaseSuccessMsg.set('Compra registrada — el stock ya se actualizó.');
          this.purchaseLines.set([]);
          this.purchaseNotes.set('');
          this.productsApi.list().subscribe((p) => this.allProducts.set(p));
          if (this.activeTab() === 'reporte') this.runReport();
        },
        error: (err) => {
          this.savingPurchase.set(false);
          this.purchaseError.set(
            err.error?.errors
              ? Object.values(err.error.errors).flat().join(' ')
              : 'No se pudo registrar la compra.',
          );
        },
      });
  }

  // --- Reporte ---

  runReport(): void {
    this.loadingReport.set(true);
    this.reportsApi
      .purchasesReport(this.reportYear(), this.reportMonth() ?? undefined)
      .subscribe((rows) => {
        this.reportRows.set(rows);
        this.loadingReport.set(false);
      });
  }

  /** Descarga el CSV del periodo del reporte (mismo año/mes elegidos arriba). */
  exportReport(): void {
    const year = this.reportYear();
    const month = this.reportMonth();
    this.purchasesApi.export(year, month ?? undefined).subscribe((blob) => {
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `compras_${year}${month ? '-' + month : ''}.csv`;
      a.click();
      URL.revokeObjectURL(url);
    });
  }
}

function round2(value: number): number {
  return Math.round(value * 100) / 100;
}
