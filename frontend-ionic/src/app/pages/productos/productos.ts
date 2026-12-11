import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { ReactiveFormsModule, FormBuilder, Validators } from '@angular/forms';
import * as XLSX from 'xlsx';
import {
  IonButton,
  IonContent,
  IonHeader,
  IonIcon,
  IonInput,
  IonItem,
  IonLabel,
  IonList,
  IonNote,
  IonSearchbar,
  IonSelect,
  IonSelectOption,
  IonText,
  IonThumbnail,
  IonTitle,
  IonToolbar,
  IonButtons,
  IonMenuButton,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import { cameraOutline, closeCircleOutline, cloudUploadOutline, downloadOutline, pricetagOutline } from 'ionicons/icons';
import { Products } from '../../services/products';
import { Categories } from '../../services/categories';
import { Suppliers } from '../../services/suppliers';
import { Product, ProductImportResult, ProductImportRow, ProductPayload, productPhotoUrl } from '../../models/product';
import { Category, DEPARTMENT_ORDER, Department, departmentLabel } from '../../models/category';
import { Supplier } from '../../models/supplier';

addIcons({
  'camera-outline': cameraOutline,
  'cloud-upload-outline': cloudUploadOutline,
  'download-outline': downloadOutline,
  'close-circle-outline': closeCircleOutline,
  'pricetag-outline': pricetagOutline,
});

/** Encabezados esperados del Excel de importación, en ese orden — ver downloadTemplate(). */
const IMPORT_HEADERS = [
  'nombre', 'codigo_barras', 'sku', 'categoria', 'proveedor',
  'precio_compra', 'precio_venta', 'iva', 'existencias', 'stock_minimo',
];
const IMPORT_EXAMPLE_ROW = [
  'Cuaderno profesional 100h', '7501234567890', 'CUAD100', 'Escritura', '',
  '10', '25', '0.16', '40', '5',
];

@Component({
  selector: 'app-productos',
  imports: [
    ReactiveFormsModule,
    IonHeader,
    IonToolbar,
    IonTitle,
    IonSearchbar,
    IonContent,
    IonList,
    IonItem,
    IonThumbnail,
    IonLabel,
    IonNote,
    IonInput,
    IonSelect,
    IonSelectOption,
    IonButton,
    IonIcon,
    IonText,
    IonButtons,
    IonMenuButton,
  ],
  templateUrl: './productos.html',
  styleUrl: './productos.scss',
})
export class Productos implements OnInit {
  private fb = inject(FormBuilder);
  private products = inject(Products);
  private categoriesApi = inject(Categories);
  private suppliersApi = inject(Suppliers);

  readonly allProducts = signal<Product[]>([]);
  readonly categories = signal<Category[]>([]);
  readonly suppliers = signal<Supplier[]>([]);
  readonly filterTerm = signal('');
  readonly editingId = signal<number | null>(null);
  readonly saving = signal(false);
  readonly errorMessage = signal<string | null>(null);
  readonly selectedFile = signal<File | null>(null);
  readonly previewUrl = signal<string | null>(null);
  /** Referencia directa para usarla desde la plantilla (necesita ser un miembro de la clase). */
  protected readonly photoUrl = productPhotoUrl;
  /** ion-select no soporta <optgroup> — se antepone el ramo al nombre en vez de agrupar de verdad. */
  protected readonly deptLabel = departmentLabel;

  // --- Importar desde Excel ---
  readonly importing = signal(false);
  readonly importResult = signal<ProductImportResult | null>(null);
  readonly importFileError = signal<string | null>(null);

  // --- Gestionar categorías (crear/borrar) ---
  readonly showCategoryManager = signal(false);
  readonly newCategoryName = signal('');
  readonly newCategoryDepartment = signal<Department>('papeleria');
  readonly savingCategory = signal(false);
  readonly deletingCategoryId = signal<number | null>(null);
  readonly categoryError = signal<string | null>(null);
  protected readonly departmentOrder = DEPARTMENT_ORDER;

  /**
   * A pedido: también busca por código de barras/SKU (no solo nombre), para
   * poder escanear un producto y encontrarlo de inmediato en vez de
   * teclear el nombre.
   */
  readonly filteredProducts = computed(() => {
    const term = this.filterTerm().toLowerCase();
    return !term
      ? this.allProducts()
      : this.allProducts().filter(
          (p) =>
            p.name.toLowerCase().includes(term) ||
            (p.barcode ?? '').toLowerCase().includes(term) ||
            (p.sku ?? '').toLowerCase().includes(term),
        );
  });

  readonly form = this.fb.group({
    name: ['', Validators.required],
    barcode: [''],
    sku: [''],
    category_id: [null as number | null, Validators.required],
    supplier_id: [null as number | null],
    purchase_price: [0, [Validators.required, Validators.min(0)]],
    sale_price: [0, [Validators.required, Validators.min(0)]],
    tax_rate: [0.16, Validators.required],
    stock: [0, [Validators.required, Validators.min(0)]],
    min_stock: [0, [Validators.required, Validators.min(0)]],
  });

  ngOnInit(): void {
    this.categoriesApi.list().subscribe((c) => this.categories.set(c));
    this.suppliersApi.list().subscribe((s) => this.suppliers.set(s));
    this.loadProducts();
    this.prefillNextSku();
  }

  /** Precarga el SKU que le tocaría al siguiente producto (se puede sobreescribir). */
  private prefillNextSku(): void {
    this.products.nextSku().subscribe((r) => this.form.patchValue({ sku: r.sku }));
  }

  loadProducts(): void {
    this.products.list().subscribe((p) => this.allProducts.set(p));
  }

  /** El input file solo guarda el File; la foto se sube aparte en save(). */
  onFileSelected(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    this.revokePreviewIfLocal();
    this.selectedFile.set(file);
    this.previewUrl.set(file ? URL.createObjectURL(file) : null);
  }

  private revokePreviewIfLocal(): void {
    const current = this.previewUrl();
    if (current?.startsWith('blob:')) {
      URL.revokeObjectURL(current);
    }
  }

  selectProduct(product: Product): void {
    this.editingId.set(product.id);
    this.errorMessage.set(null);
    this.revokePreviewIfLocal();
    this.selectedFile.set(null);
    this.previewUrl.set(productPhotoUrl(product));
    this.form.setValue({
      name: product.name,
      barcode: product.barcode ?? '',
      sku: product.sku ?? '',
      category_id: product.category_id,
      supplier_id: product.supplier_id,
      purchase_price: Number(product.purchase_price),
      sale_price: Number(product.sale_price),
      tax_rate: Number(product.tax_rate),
      stock: product.stock,
      min_stock: product.min_stock,
    });
  }

  newProduct(): void {
    this.editingId.set(null);
    this.errorMessage.set(null);
    this.revokePreviewIfLocal();
    this.selectedFile.set(null);
    this.previewUrl.set(null);
    this.form.reset({
      name: '',
      barcode: '',
      sku: '',
      category_id: null,
      supplier_id: null,
      purchase_price: 0,
      sale_price: 0,
      tax_rate: 0.16,
      stock: 0,
      min_stock: 0,
    });
    this.prefillNextSku();
  }

  save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      this.errorMessage.set('Falta completar algún campo obligatorio, como la categoría.');
      return;
    }

    this.saving.set(true);
    this.errorMessage.set(null);

    const raw = this.form.getRawValue();
    // El formulario ya pasó form.invalid arriba, así que category_id, etc.
    // no son null en la práctica — el "!" solo se lo confirma a TypeScript.
    const payload: ProductPayload = {
      name: raw.name!,
      barcode: raw.barcode || null,
      sku: raw.sku || null,
      category_id: raw.category_id!,
      supplier_id: raw.supplier_id || null,
      purchase_price: raw.purchase_price!,
      sale_price: raw.sale_price!,
      tax_rate: raw.tax_rate!,
      stock: raw.stock!,
      min_stock: raw.min_stock!,
    };

    const id = this.editingId();
    const request = id ? this.products.update(id, payload) : this.products.create(payload);
    const photo = this.selectedFile();

    request.subscribe({
      next: (product) => {
        if (!photo) {
          this.finishSave();
          return;
        }
        this.products.uploadPhoto(product.id, photo).subscribe({
          next: () => this.finishSave(),
          error: () => {
            this.saving.set(false);
            this.errorMessage.set('El producto se guardó, pero la foto no se pudo subir.');
            this.loadProducts();
          },
        });
      },
      error: (err) => {
        this.saving.set(false);
        this.errorMessage.set(
          err.error?.errors
            ? Object.values(err.error.errors).flat().join(' ')
            : 'No se pudo guardar el producto.',
        );
      },
    });
  }

  private finishSave(): void {
    this.saving.set(false);
    this.loadProducts();
    this.newProduct();
  }

  deactivate(id: number): void {
    this.products.deactivate(id).subscribe(() => {
      this.loadProducts();
      this.newProduct();
    });
  }

  // --- Gestionar categorías ---

  toggleCategoryManager(): void {
    this.showCategoryManager.update((v) => !v);
    this.categoryError.set(null);
  }

  createCategory(): void {
    const name = this.newCategoryName().trim();
    if (!name) return;

    this.savingCategory.set(true);
    this.categoryError.set(null);
    this.categoriesApi.create({ name, department: this.newCategoryDepartment() }).subscribe({
      next: () => {
        this.savingCategory.set(false);
        this.newCategoryName.set('');
        this.categoriesApi.list().subscribe((c) => this.categories.set(c));
      },
      error: (err) => {
        this.savingCategory.set(false);
        this.categoryError.set(err.error?.errors ? Object.values(err.error.errors).flat().join(' ') : 'No se pudo crear la categoría.');
      },
    });
  }

  /** El backend la bloquea (422) si todavía hay productos en esa categoría — el mensaje que regresa ya explica por qué. */
  deleteCategory(category: Category): void {
    this.deletingCategoryId.set(category.id);
    this.categoryError.set(null);
    this.categoriesApi.delete(category.id).subscribe({
      next: () => {
        this.deletingCategoryId.set(null);
        this.categories.update((list) => list.filter((c) => c.id !== category.id));
      },
      error: (err) => {
        this.deletingCategoryId.set(null);
        this.categoryError.set(err.error?.message ?? 'No se pudo eliminar la categoría.');
      },
    });
  }

  // --- Importar productos desde Excel ---

  /** Excel en blanco solo con los encabezados (+ una fila de ejemplo) — para que el dueño sepa exactamente qué columnas llenar. */
  downloadTemplate(): void {
    const sheet = XLSX.utils.aoa_to_sheet([IMPORT_HEADERS, IMPORT_EXAMPLE_ROW]);
    const workbook = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(workbook, sheet, 'Productos');
    XLSX.writeFile(workbook, 'plantilla-productos.xlsx');
  }

  /**
   * Mismo formato que downloadTemplate() (mismos encabezados, mismo .xlsx) a
   * propósito: así se puede exportar el catálogo, agregarle una fila nueva a
   * mano, y reimportar ese mismo archivo con "Importar productos".
   */
  exportProducts(): void {
    const suppliersById = new Map(this.suppliers().map((s) => [s.id, s.name]));
    const rows = this.allProducts().map((p) => [
      p.name,
      p.barcode ?? '',
      p.sku ?? '',
      p.category?.name ?? '',
      (p.supplier_id ? suppliersById.get(p.supplier_id) : '') ?? '',
      p.purchase_price,
      p.sale_price,
      p.tax_rate,
      p.stock,
      p.min_stock,
    ]);
    const sheet = XLSX.utils.aoa_to_sheet([IMPORT_HEADERS, ...rows]);
    const workbook = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(workbook, sheet, 'Productos');
    XLSX.writeFile(workbook, `productos_${new Date().toISOString().slice(0, 10)}.xlsx`);
  }

  onImportFileSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    input.value = ''; // permite volver a elegir el mismo archivo después (ej. tras corregirlo)
    if (file) this.runImport(file);
  }

  private async runImport(file: File): Promise<void> {
    this.importing.set(true);
    this.importResult.set(null);
    this.importFileError.set(null);

    let rows: ProductImportRow[];
    try {
      rows = await parseProductImportFile(file);
    } catch {
      this.importing.set(false);
      this.importFileError.set('No se pudo leer el archivo — revisa que sea un Excel (.xlsx) válido.');
      return;
    }

    if (rows.length === 0) {
      this.importing.set(false);
      this.importFileError.set('El archivo no tiene filas con datos.');
      return;
    }

    this.products.importRows(rows).subscribe({
      next: (result) => {
        this.importing.set(false);
        this.importResult.set(result);
        this.loadProducts();
      },
      error: () => {
        this.importing.set(false);
        this.importFileError.set('No se pudo importar el archivo.');
      },
    });
  }
}

/**
 * Lee el Excel con SheetJS y arma las filas tal como las espera el backend
 * (ver ProductController::import). Se lee con header:1 (arreglo de arreglos)
 * en vez de dejar que SheetJS arme los objetos solo, para poder normalizar
 * los encabezados (minúsculas, sin espacios) — así "Nombre" o " nombre "
 * en el Excel del dueño no rompen el import por un detalle de captura.
 */
async function parseProductImportFile(file: File): Promise<ProductImportRow[]> {
  const buffer = await file.arrayBuffer();
  const workbook = XLSX.read(buffer, { type: 'array' });
  const sheet = workbook.Sheets[workbook.SheetNames[0]];
  const raw: unknown[][] = XLSX.utils.sheet_to_json(sheet, { header: 1, defval: null });

  const [headerRow, ...dataRows] = raw;
  if (!headerRow) return [];
  const headers = (headerRow as unknown[]).map((h) => String(h ?? '').trim().toLowerCase());

  return dataRows
    .map((cells, i) => ({ rowNum: i + 2, cells })) // +2: fila 1 es el encabezado, y Excel cuenta desde 1
    .filter(({ cells }) => cells.some((cell) => cell !== null && String(cell).trim() !== ''))
    .map(({ rowNum, cells }) => {
      const byHeader: Record<string, unknown> = {};
      headers.forEach((h, i) => (byHeader[h] = cells[i]));
      return toImportRow(rowNum, byHeader);
    });
}

function toImportRow(row: number, raw: Record<string, unknown>): ProductImportRow {
  const text = (v: unknown): string => (v == null ? '' : String(v).trim());
  const optionalNumber = (v: unknown): number | null => {
    const s = text(v);
    return s === '' ? null : Number(s);
  };

  return {
    row,
    name: text(raw['nombre']),
    barcode: text(raw['codigo_barras']) || null,
    sku: text(raw['sku']) || null,
    category: text(raw['categoria']),
    supplier: text(raw['proveedor']) || null,
    purchase_price: Number(text(raw['precio_compra'])),
    sale_price: Number(text(raw['precio_venta'])),
    tax_rate: optionalNumber(raw['iva']),
    stock: optionalNumber(raw['existencias']),
    min_stock: optionalNumber(raw['stock_minimo']),
  };
}
