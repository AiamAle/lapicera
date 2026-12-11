import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { forkJoin } from 'rxjs';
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

type DeptFilter = 'todos' | 'consumibles' | 'calceteria';

@Component({
  selector: 'app-consumibles',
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
  templateUrl: './consumibles.html',
  styleUrl: './consumibles.scss',
})
export class Consumibles implements OnInit {
  private productsApi = inject(Products);

  readonly search = signal('');
  readonly deptFilter = signal<DeptFilter>('todos');
  readonly loading = signal(true);
  readonly bestSellers = signal<BestSeller[]>([]);
  protected readonly photoUrl = productPhotoUrl;

  private readonly consumiblesYCalceteria = signal<Product[]>([]);

  readonly filtered = computed(() => {
    const term = this.search().toLowerCase();
    const dept = this.deptFilter();

    return this.consumiblesYCalceteria().filter((p) => {
      const matchesSearch = !term || p.name.toLowerCase().includes(term);
      const matchesDept = dept === 'todos' || p.category?.department === dept;
      return matchesSearch && matchesDept;
    });
  });

  readonly maxBestSellerQty = computed(() =>
    Math.max(1, ...this.bestSellers().map((b) => b.total_quantity)),
  );

  ngOnInit(): void {
    forkJoin({
      consumibles: this.productsApi.list('consumibles'),
      calceteria: this.productsApi.list('calceteria'),
    }).subscribe(({ consumibles, calceteria }) => {
      this.consumiblesYCalceteria.set([...consumibles, ...calceteria]);
      this.loading.set(false);
    });

    forkJoin({
      consumibles: this.productsApi.bestSellers('consumibles', 8),
      calceteria: this.productsApi.bestSellers('calceteria', 8),
    }).subscribe(({ consumibles, calceteria }) => {
      this.bestSellers.set(
        [...consumibles, ...calceteria].sort((a, b) => b.total_quantity - a.total_quantity).slice(0, 8),
      );
    });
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
