import { Component, OnInit, inject, signal } from '@angular/core';
import {
  IonContent,
  IonHeader,
  IonLabel,
  IonSegment,
  IonSegmentButton,
  IonTitle,
  IonToolbar,
  IonButtons,
  IonMenuButton,
} from '@ionic/angular';
import { Reports, SellerTotal } from '../../services/reports';
import { Products } from '../../services/products';
import { BestSeller } from '../../models/product';
import { SupplierPurchaseReport } from '../../models/purchase';
import { DateRangePeriod, dateRangeFor } from '../../core/date-range';

const MEDALS = ['🥇', '🥈', '🥉'];

interface BarDatum {
  label: string;
  value: number;
  heightPct: number;
}

interface DonutSegment {
  label: string;
  color: string;
  count: number;
  total: number;
  dash: number;
  offset: number;
}

interface SupplierBar {
  name: string;
  total: number;
  pct16: number;
  pct0: number;
}

const PAYMENT_LABELS: Record<string, string> = {
  efectivo: 'Efectivo',
  tarjeta: 'Tarjeta',
  transferencia: 'Transferencia',
};
const PAYMENT_COLORS: Record<string, string> = {
  efectivo: '#16a34a',
  tarjeta: '#2563eb',
  transferencia: '#b45309',
};

@Component({
  selector: 'app-reportes',
  imports: [
    IonHeader,
    IonToolbar,
    IonTitle,
    IonContent,
    IonSegment,
    IonSegmentButton,
    IonLabel,
    IonButtons,
    IonMenuButton,
  ],
  templateUrl: './reportes.html',
  styleUrl: './reportes.scss',
})
export class Reportes implements OnInit {
  private reportsApi = inject(Reports);
  private productsApi = inject(Products);

  readonly salesBarChart = signal<BarDatum[]>([]);
  readonly bestSellers = signal<BestSeller[]>([]);
  readonly paymentDonut = signal<DonutSegment[]>([]);
  readonly supplierBars = signal<SupplierBar[]>([]);
  readonly sellerRows = signal<SellerTotal[]>([]);
  readonly sellerPeriod = signal<DateRangePeriod>('month');
  readonly sellerError = signal(false);

  readonly maxBestSellerQty = signal(1);
  readonly maxSupplierTotal = signal(1);
  readonly maxSellerTotal = signal(1);

  ngOnInit(): void {
    // Las 5 tarjetas piden sus datos en paralelo, cada una independiente —
    // ninguna espera a las demás para pintarse (antes un solo `loading`
    // ocultaba TODO el dashboard hasta que la más lenta de las 5
    // terminaba, dejando una pantalla en blanco sin ningún aviso mientras
    // tanto; ahora cada tarjeta muestra su propio "sin datos todavía" y se
    // actualiza sola en cuanto le llega su respuesta).
    this.reportsApi.salesByDay(30).subscribe((days) => this.buildSalesBarChart(days));
    this.productsApi.bestSellers(undefined, 10).subscribe((rows) => {
      this.bestSellers.set(rows);
      this.maxBestSellerQty.set(Math.max(1, ...rows.map((r) => r.total_quantity)));
    });
    this.reportsApi.byPaymentMethod(30).subscribe((rows) => this.buildPaymentDonut(rows));
    this.reportsApi.purchasesReport(new Date().getFullYear()).subscribe((rows) => this.buildSupplierBars(rows));
    this.loadSellers();
  }

  setSellerPeriod(period: DateRangePeriod): void {
    this.sellerPeriod.set(period);
    this.loadSellers();
  }

  medal(index: number): string {
    return MEDALS[index] ?? '';
  }

  private loadSellers(): void {
    this.sellerError.set(false);
    const { from, to } = dateRangeFor(this.sellerPeriod());
    this.reportsApi.bySeller(from, to).subscribe({
      next: (rows) => {
        this.sellerRows.set(rows);
        this.maxSellerTotal.set(Math.max(1, ...rows.map((r) => r.total)));
      },
      // Para distinguir "no hay ventas todavía" (rows = []) de "el backend
      // no respondió" — antes ambos casos se veían igual de vacíos en
      // pantalla, sin pista de cuál era.
      error: () => {
        this.sellerRows.set([]);
        this.sellerError.set(true);
      },
    });
  }

  private buildSalesBarChart(days: { date: string; total: number }[]): void {
    const max = Math.max(1, ...days.map((d) => d.total));
    this.salesBarChart.set(
      days.map((d) => ({
        label: new Date(d.date + 'T00:00:00').getDate().toString(),
        value: d.total,
        heightPct: Math.max(3, Math.round((d.total / max) * 100)),
      })),
    );
  }

  private buildPaymentDonut(rows: { payment_method: string; total: number; count: number }[]): void {
    const total = rows.reduce((sum, r) => sum + r.total, 0) || 1;
    let cumulative = 0;
    this.paymentDonut.set(
      rows.map((r) => {
        const dash = (r.total / total) * 100;
        const seg: DonutSegment = {
          label: PAYMENT_LABELS[r.payment_method] ?? r.payment_method,
          color: PAYMENT_COLORS[r.payment_method] ?? '#94a3b8',
          count: r.count,
          total: r.total,
          dash,
          offset: -cumulative,
        };
        cumulative += dash;
        return seg;
      }),
    );
  }

  private buildSupplierBars(rows: SupplierPurchaseReport[]): void {
    // r.total/subtotal_16/subtotal_0 llegan como string (cast decimal:2 de
    // Eloquent) — hay que convertirlos antes de hacer aritmética con ellos.
    const max = Math.max(1, ...rows.map((r) => Number(r.total)));
    this.maxSupplierTotal.set(max);
    this.supplierBars.set(
      rows.map((r) => ({
        name: r.supplier_name,
        total: Number(r.total),
        pct16: (Number(r.subtotal_16) / max) * 100,
        pct0: (Number(r.subtotal_0) / max) * 100,
      })),
    );
  }
}
