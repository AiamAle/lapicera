import { Component, OnDestroy, computed, inject, input, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { Sale } from '../../models/sale';
import { Auth } from '../../core/auth';
import { API_URL } from '../../core/config';

@Component({
  selector: 'app-ticket',
  imports: [DatePipe],
  templateUrl: './ticket.html',
  styleUrl: './ticket.scss',
})
export class Ticket implements OnDestroy {
  private auth = inject(Auth);

  readonly sale = input.required<Sale>();
  /** Encabezado del ticket: lo que cada negocio captura en "Mi negocio". */
  readonly store = computed(() => this.auth.user()?.business);
  readonly logoSrc = computed(() => {
    const url = this.store()?.logo_url;
    return url ? API_URL + url : null;
  });

  /** Suma de cantidades de todas las líneas — para el renglón "No. de artículos". */
  readonly itemCount = computed(
    () => this.sale().items?.reduce((sum, item) => sum + item.quantity, 0) ?? 0,
  );

  /**
   * Se imprime UN ticket por trabajo de impresión (antes se metían "Copia
   * Cliente" + "Copia Negocio" juntas en el mismo rollo, y salían las dos
   * pegadas — de ahí el "se imprime doble"). Si hace falta otra copia,
   * el mismo botón cambia a "Imprimir copia" después de la primera vez
   * (ver `hasPrinted` y ticket.html) — vuelve a imprimir el mismo ticket,
   * marcado como copia, cuantas veces haga falta.
   */
  /** Cambia el botón a "Imprimir copia" — afterprint dispara al cerrar el diálogo, se haya impreso o cancelado. */
  readonly hasPrinted = signal(false);
  private readonly onAfterPrint = () => this.hasPrinted.set(true);

  constructor() {
    window.addEventListener('afterprint', this.onAfterPrint);
  }

  ngOnDestroy(): void {
    window.removeEventListener('afterprint', this.onAfterPrint);
  }

  print(): void {
    window.print();
  }

  paymentLabel(method: string): string {
    return { efectivo: 'Efectivo', tarjeta: 'Tarjeta', transferencia: 'Transferencia' }[method] ?? method;
  }
}
