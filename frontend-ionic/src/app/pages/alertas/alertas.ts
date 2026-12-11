import { Component, OnInit, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import {
  IonBadge,
  IonButton,
  IonContent,
  IonHeader,
  IonInput,
  IonItem,
  IonLabel,
  IonList,
  IonThumbnail,
  IonTitle,
  IonToolbar,
  IonButtons,
  IonMenuButton,
} from '@ionic/angular';
import { Products } from '../../services/products';
import { ProductAlert, StockStatus, productPhotoUrl } from '../../models/product';

@Component({
  selector: 'app-alertas',
  imports: [
    FormsModule,
    IonHeader,
    IonToolbar,
    IonTitle,
    IonContent,
    IonList,
    IonItem,
    IonThumbnail,
    IonLabel,
    IonBadge,
    IonButton,
    IonInput,
    IonButtons,
    IonMenuButton,
  ],
  templateUrl: './alertas.html',
  styleUrl: './alertas.scss',
})
export class Alertas implements OnInit {
  readonly alerts = signal<ProductAlert[]>([]);
  readonly loading = signal(true);
  readonly restockingId = signal<number | null>(null);
  readonly restockQty = signal<number>(10);
  protected readonly photoUrl = productPhotoUrl;

  get outOfStockCount(): number {
    return this.alerts().filter((a) => a.status === 'agotado').length;
  }

  get lowStockCount(): number {
    return this.alerts().filter((a) => a.status === 'bajo').length;
  }

  constructor(private products: Products) {}

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.products.alerts().subscribe((alerts) => {
      this.alerts.set(alerts);
      this.loading.set(false);
    });
  }

  statusLabel(status: string): string {
    return { agotado: 'Agotado', bajo: 'Quedan pocos', suficiente: 'Suficiente' }[status] ?? status;
  }

  /** Solo para el color del <ion-badge> — el texto/lógica de estado siguen viniendo del backend. */
  protected statusColor(status: StockStatus): 'danger' | 'warning' | 'success' {
    return ({ agotado: 'danger', bajo: 'warning', suficiente: 'success' } as const)[status];
  }

  startRestock(alert: ProductAlert): void {
    this.restockingId.set(alert.id);
    this.restockQty.set(Math.max(alert.min_stock - alert.stock, 5));
  }

  cancelRestock(): void {
    this.restockingId.set(null);
  }

  confirmRestock(alert: ProductAlert): void {
    const addQty = this.restockQty();
    if (!addQty || addQty <= 0) return;

    this.products.update(alert.id, { stock: alert.stock + addQty }).subscribe(() => {
      this.restockingId.set(null);
      this.load();
    });
  }
}
