import { Component, OnInit, computed, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { DatePipe } from '@angular/common';
import { Sales } from '../../services/sales';
import { Sale } from '../../models/sale';
import { Ticket } from '../../shared/ticket/ticket';
import { DateRangePeriod, dateRangeFor } from '../../core/date-range';
import { Auth } from '../../core/auth';

@Component({
  selector: 'app-ventas',
  imports: [FormsModule, DatePipe, Ticket],
  templateUrl: './ventas.html',
  styleUrl: './ventas.scss',
})
export class Ventas implements OnInit {
  readonly sales = signal<Sale[]>([]);
  readonly loading = signal(true);
  readonly selected = signal<Sale | null>(null);
  readonly cancelling = signal(false);
  readonly cancelReason = signal('');
  readonly errorMessage = signal<string | null>(null);

  readonly folioSearch = signal('');
  readonly dateSearch = signal('');
  readonly hasActiveSearch = computed(() => !!this.folioSearch().trim() || !!this.dateSearch());
  private searchTimeout?: ReturnType<typeof setTimeout>;

  constructor(
    private salesApi: Sales,
    public auth: Auth,
  ) {}

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.loading.set(true);
    const params: Record<string, string> = {};
    const folio = this.folioSearch().trim();
    if (folio) params['folio'] = folio;
    if (this.dateSearch()) {
      params['from'] = this.dateSearch();
      params['to'] = this.dateSearch();
    }
    this.salesApi.list(params).subscribe((res) => {
      this.sales.set(res.data);
      this.loading.set(false);
    });
  }

  /** Espera a que dejen de teclear (300ms) antes de pedirle al backend — evita una petición por letra. */
  onFolioInput(value: string): void {
    this.folioSearch.set(value);
    clearTimeout(this.searchTimeout);
    this.searchTimeout = setTimeout(() => this.load(), 300);
  }

  onDateChange(value: string): void {
    this.dateSearch.set(value);
    this.load();
  }

  clearSearch(): void {
    this.folioSearch.set('');
    this.dateSearch.set('');
    this.load();
  }

  view(sale: Sale): void {
    this.errorMessage.set(null);
    this.cancelling.set(false);
    // Recargamos el detalle completo (con items) para el ticket.
    this.salesApi.show(sale.id).subscribe((full) => this.selected.set(full));
  }

  closeDetail(): void {
    this.selected.set(null);
    this.cancelling.set(false);
  }

  startCancel(): void {
    this.cancelReason.set('');
    this.cancelling.set(true);
  }

  confirmCancel(sale: Sale): void {
    if (!this.cancelReason().trim()) {
      this.errorMessage.set('Escribe un motivo de cancelación.');
      return;
    }

    this.salesApi.cancel(sale.id, this.cancelReason()).subscribe({
      next: (updated) => {
        this.selected.set(updated);
        this.cancelling.set(false);
        this.load();
      },
      error: () => this.errorMessage.set('No se pudo cancelar la venta.'),
    });
  }

  statusLabel(status: string): string {
    return status === 'cancelada' ? 'Cancelada' : 'Completada';
  }

  /** Descarga el CSV del periodo (se abre directo en Excel). */
  exportPeriod(period: Exclude<DateRangePeriod, 'all'>): void {
    const { from, to } = dateRangeFor(period);
    this.salesApi.export(from, to).subscribe((blob) => {
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `ventas_${to}.csv`;
      a.click();
      URL.revokeObjectURL(url);
    });
  }
}
