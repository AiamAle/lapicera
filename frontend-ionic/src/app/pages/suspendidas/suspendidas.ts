import { Component, OnInit, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { Router } from '@angular/router';
import {
  IonButton,
  IonCard,
  IonCardContent,
  IonCardHeader,
  IonCardSubtitle,
  IonCardTitle,
  IonContent,
  IonHeader,
  IonIcon,
  IonTitle,
  IonToolbar,
  IonButtons,
  IonMenuButton,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import { playOutline, printOutline, trashOutline } from 'ionicons/icons';
import { HeldSales } from '../../services/held-sales';
import { HeldSale } from '../../models/held-sale';
import { DateRangePeriod, dateRangeFor } from '../../core/date-range';

addIcons({
  'play-outline': playOutline,
  'trash-outline': trashOutline,
  'print-outline': printOutline,
});

@Component({
  selector: 'app-suspendidas',
  imports: [
    DatePipe,
    IonHeader,
    IonToolbar,
    IonTitle,
    IonContent,
    IonCard,
    IonCardHeader,
    IonCardTitle,
    IonCardSubtitle,
    IonCardContent,
    IonButton,
    IonIcon,
    IonButtons,
    IonMenuButton,
  ],
  templateUrl: './suspendidas.html',
  styleUrl: './suspendidas.scss',
})
export class Suspendidas implements OnInit {
  private heldSalesApi = inject(HeldSales);
  private router = inject(Router);

  readonly heldSales = signal<HeldSale[]>([]);
  readonly loading = signal(true);
  /** Solo para el encabezado del reporte impreso (ver printReport()). */
  readonly today = new Date();

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.heldSalesApi.list().subscribe((list) => {
      this.heldSales.set(list);
      this.loading.set(false);
    });
  }

  /**
   * Se borra del servidor ANTES de navegar, para que dos cajeros no puedan
   * recuperar la misma venta suspendida al mismo tiempo.
   */
  recover(heldSale: HeldSale): void {
    this.heldSalesApi.markRecovered(heldSale.id).subscribe(() => {
      this.heldSalesApi.queueForRecovery(heldSale);
      this.router.navigateByUrl('/pos');
    });
  }

  discard(id: number): void {
    this.heldSalesApi.discard(id).subscribe(() => this.load());
  }

  /** A pedido: reporte imprimible de las ventas suspendidas actuales (mismo patrón que el ticket). */
  printReport(): void {
    window.print();
  }

  /** A pedido: historial de suspendidas ya vendidas o descartadas, no solo las pendientes de arriba. */
  exportHistory(period: Exclude<DateRangePeriod, 'all'>): void {
    const { from, to } = dateRangeFor(period);
    this.heldSalesApi.export(from, to).subscribe((blob) => {
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `ventas_suspendidas_${to}.csv`;
      a.click();
      URL.revokeObjectURL(url);
    });
  }
}
