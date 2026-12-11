import { Component, OnInit, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { forkJoin } from 'rxjs';
import {
  IonButton,
  IonCard,
  IonCardContent,
  IonCardHeader,
  IonCardTitle,
  IonContent,
  IonHeader,
  IonTitle,
  IonToolbar,
  IonButtons,
  IonMenuButton,
} from '@ionic/angular';
import { Products } from '../../services/products';
import { Sales } from '../../services/sales';
import { Reports, DailySales, PaymentMethodTotal } from '../../services/reports';
import { HeldSales } from '../../services/held-sales';
import { Auth } from '../../core/auth';

interface BarDatum {
  label: string;
  value: number;
  heightPct: number;
}

interface DonutSegment {
  label: string;
  color: string;
  count: number;
  dash: number;
  offset: number;
}

interface PaymentDonutSegment {
  label: string;
  color: string;
  total: number;
  count: number;
  dash: number;
  offset: number;
}

const DAY_LABELS = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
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
  selector: 'app-inicio',
  imports: [
    RouterLink,
    IonHeader,
    IonToolbar,
    IonTitle,
    IonContent,
    IonCard,
    IonCardHeader,
    IonCardTitle,
    IonCardContent,
    IonButton,
    IonButtons,
    IonMenuButton,
  ],
  templateUrl: './inicio.html',
  styleUrl: './inicio.scss',
})
export class Inicio implements OnInit {
  readonly ventasHoy = signal(0);
  readonly numVentasHoy = signal(0);
  readonly suspendidasCount = signal(0);
  readonly productosEnCatalogo = signal(0);
  readonly alertasStock = signal(0);
  readonly loading = signal(true);

  readonly barChart = signal<BarDatum[]>([]);
  readonly donutSegments = signal<DonutSegment[]>([]);
  readonly donutTotal = signal(0);
  readonly paymentDonut = signal<PaymentDonutSegment[]>([]);

  constructor(
    public auth: Auth,
    private products: Products,
    private sales: Sales,
    private reports: Reports,
    private heldSales: HeldSales,
  ) {}

  ngOnInit(): void {
    const today = new Date().toISOString().slice(0, 10);

    this.sales.list({ from: today, to: today }).subscribe((res) => {
      // Una venta cancelada ya no es una venta: no debe contar ni sumar.
      const completadas = res.data.filter((s) => s.status === 'completada');
      this.numVentasHoy.set(completadas.length);
      this.ventasHoy.set(completadas.reduce((sum, s) => sum + Number(s.total), 0));
    });

    this.heldSales.list().subscribe((list) => this.suspendidasCount.set(list.length));

    // Gráficas, catálogo y estado de inventario: cajero y admin ven lo
    // mismo — son los mismos datos que un cajero ya puede consultar en
    // Punto de Venta/Inventario/Ventas (ver routes/api.php), solo que
    // resumidos aquí para que Inicio no se vea tan vacío. Lo que sigue
    // siendo exclusivo de admin (Compras a proveedores, Top Vendedores,
    // administrar catálogo/trabajadores) nunca apareció en Inicio para
    // nadie, así que eso no cambia.
    forkJoin({
      products: this.products.list(),
      alerts: this.products.alerts(),
    }).subscribe(({ products, alerts }) => {
      this.productosEnCatalogo.set(products.length);
      this.alertasStock.set(alerts.length);

      const bajo = alerts.filter((a) => a.status === 'bajo').length;
      const agotado = alerts.filter((a) => a.status === 'agotado').length;
      this.buildDonut(products.length, bajo, agotado);
      this.loading.set(false);
    });

    this.reports.salesByDay(7).subscribe((days) => this.buildBarChart(days));
    this.reports.byPaymentMethod(30).subscribe((rows) => this.buildPaymentDonut(rows));
  }

  private buildBarChart(days: DailySales[]): void {
    const max = Math.max(1, ...days.map((d) => d.total));
    this.barChart.set(
      days.map((d) => ({
        label: DAY_LABELS[new Date(d.date + 'T00:00:00').getDay()],
        value: d.total,
        heightPct: Math.max(4, Math.round((d.total / max) * 100)),
      })),
    );
  }

  private buildDonut(total: number, bajo: number, agotado: number): void {
    const suficiente = Math.max(total - bajo - agotado, 0);
    const denom = total || 1;
    const parts = [
      { label: 'Suficiente', color: '#16a34a', count: suficiente },
      { label: 'Quedan pocos', color: '#b45309', count: bajo },
      { label: 'Agotado', color: '#dc2626', count: agotado },
    ];

    let cumulative = 0;
    this.donutTotal.set(total);
    this.donutSegments.set(
      parts.map((p) => {
        const dash = (p.count / denom) * 100;
        const seg = { ...p, dash, offset: -cumulative };
        cumulative += dash;
        return seg;
      }),
    );
  }

  private buildPaymentDonut(rows: PaymentMethodTotal[]): void {
    const total = rows.reduce((sum, r) => sum + r.total, 0) || 1;
    let cumulative = 0;
    this.paymentDonut.set(
      rows.map((r) => {
        const dash = (r.total / total) * 100;
        const seg: PaymentDonutSegment = {
          label: PAYMENT_LABELS[r.payment_method] ?? r.payment_method,
          color: PAYMENT_COLORS[r.payment_method] ?? '#94a3b8',
          total: r.total,
          count: r.count,
          dash,
          offset: -cumulative,
        };
        cumulative += dash;
        return seg;
      }),
    );
  }
}
