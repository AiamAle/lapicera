import { Component, OnInit, computed, signal } from '@angular/core';
import {
  IonBadge,
  IonCard,
  IonCardContent,
  IonCardHeader,
  IonCardTitle,
  IonContent,
  IonHeader,
  IonItem,
  IonLabel,
  IonList,
  IonSearchbar,
  IonSelect,
  IonSelectOption,
  IonThumbnail,
  IonTitle,
  IonToolbar,
  IonButtons,
  IonMenuButton,
} from '@ionic/angular';
import { Products } from '../../services/products';
import { BestSeller, Product, StockStatus, productPhotoUrl } from '../../models/product';

@Component({
  selector: 'app-inventario',
  imports: [
    IonHeader,
    IonToolbar,
    IonTitle,
    IonSearchbar,
    IonContent,
    IonCard,
    IonCardHeader,
    IonCardTitle,
    IonCardContent,
    IonItem,
    IonSelect,
    IonSelectOption,
    IonList,
    IonThumbnail,
    IonLabel,
    IonBadge,
    IonButtons,
    IonMenuButton,
  ],
  templateUrl: './inventario.html',
  styleUrl: './inventario.scss',
})
export class Inventario implements OnInit {
  readonly products = signal<Product[]>([]);
  readonly search = signal('');
  readonly departmentFilter = signal<string>('todas');
  readonly loading = signal(true);
  readonly bestSellers = signal<BestSeller[]>([]);
  protected readonly photoUrl = productPhotoUrl;

  readonly maxBestSellerQty = computed(() =>
    Math.max(1, ...this.bestSellers().map((b) => b.total_quantity)),
  );

  readonly filtered = computed(() => {
    const term = this.search().toLowerCase();
    const dept = this.departmentFilter();

    return this.products().filter((p) => {
      const matchesSearch = !term || p.name.toLowerCase().includes(term) || p.barcode?.includes(term);
      const matchesDept = dept === 'todas' || p.category?.department === dept;
      return matchesSearch && matchesDept;
    });
  });

  readonly lowStockCount = computed(
    () => this.products().filter((p) => this.status(p) !== 'suficiente').length,
  );
  readonly outOfStockCount = computed(
    () => this.products().filter((p) => this.status(p) === 'agotado').length,
  );

  constructor(private products$: Products) {}

  ngOnInit(): void {
    this.products$.list().subscribe((products) => {
      this.products.set(products);
      this.loading.set(false);
    });
    // Sin filtro de departamento: ranking de toda la tienda, no solo un
    // departamento — a diferencia de Consumibles, que combina dos.
    this.products$.bestSellers(undefined, 8).subscribe((list) => this.bestSellers.set(list));
  }

  status(p: Product): StockStatus {
    if (p.stock <= 0) return 'agotado';
    if (p.stock <= p.min_stock) return 'bajo';
    return 'suficiente';
  }

  statusLabel(status: StockStatus): string {
    return { agotado: 'Agotado', bajo: 'Quedan pocos', suficiente: 'Suficiente' }[status];
  }

  /** Color de ion-badge para cada estado — no existe en la versión PC (ahí era una clase CSS). */
  statusColor(status: StockStatus): string {
    return { agotado: 'danger', bajo: 'warning', suficiente: 'success' }[status];
  }
}
