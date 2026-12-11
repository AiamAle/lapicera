import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { DatePipe } from '@angular/common';
import {
  IonButton,
  IonChip,
  IonContent,
  IonHeader,
  IonIcon,
  IonInput,
  IonItem,
  IonLabel,
  IonList,
  IonNote,
  IonTitle,
  IonToolbar,
  IonButtons,
  IonMenuButton,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import { closeOutline } from 'ionicons/icons';
import { CashClosings } from '../../services/cash-closings';
import { CashClosing, CashClosingSummary, Expense } from '../../models/cash-closing';
import { CashOpenings } from '../../services/cash-openings';
import { Auth } from '../../core/auth';
import { dateRangeFor } from '../../core/date-range';

addIcons({
  'close-outline': closeOutline,
});

const TODAY = dateRangeFor('today').to!;

@Component({
  selector: 'app-cierre-caja',
  imports: [
    FormsModule,
    DatePipe,
    IonHeader,
    IonToolbar,
    IonTitle,
    IonContent,
    IonList,
    IonItem,
    IonLabel,
    IonNote,
    IonInput,
    IonButton,
    IonIcon,
    IonChip,
    IonButtons,
    IonMenuButton,
  ],
  templateUrl: './cierre-caja.html',
  styleUrl: './cierre-caja.scss',
})
export class CierreCaja implements OnInit {
  private api = inject(CashClosings);
  private openingsApi = inject(CashOpenings);
  protected auth = inject(Auth);

  protected readonly today = TODAY;

  readonly date = signal(TODAY);
  readonly summary = signal<CashClosingSummary | null>(null);
  readonly expenses = signal<Expense[]>([]);
  readonly newExpenseDesc = signal('');
  readonly newExpenseAmount = signal<number | null>(null);
  readonly finalCount = signal<number | null>(null);
  readonly saving = signal(false);
  readonly saved = signal(false);
  readonly errorMessage = signal<string | null>(null);

  // Registrar o corregir el fondo inicial de este día. Registrar (primera
  // vez, opening_amount todavía null) lo puede hacer cualquiera — mismo
  // criterio que el aviso automático al iniciar sesión: "quien sea el
  // primero en entrar, cajero o admin". Corregir un fondo que YA existe es
  // admin-only (el botón solo aparece para admin en ese caso — ver
  // cierre-caja.html): sobrescribir algo ya registrado es más delicado
  // que registrarlo la primera vez.
  readonly editingOpening = signal(false);
  readonly openingEditValue = signal<number | null>(null);
  readonly savingOpeningEdit = signal(false);

  readonly list = signal<CashClosing[]>([]);
  readonly loadingList = signal(true);

  readonly expensesTotal = computed(() => this.expenses().reduce((sum, e) => sum + e.amount, 0));

  /** Vista previa en pantalla — el servidor siempre recalcula al guardar. */
  readonly expectedCash = computed(
    () => (this.summary()?.opening_amount ?? 0) + (this.summary()?.cash_sales ?? 0) - this.expensesTotal(),
  );

  readonly difference = computed(() => (this.finalCount() ?? 0) - this.expectedCash());

  ngOnInit(): void {
    this.loadSummary();
    this.loadList();
  }

  onDateChange(date: string): void {
    this.date.set(date);
    // Bug real: sin esto, los gastos/conteo que ya se habían escrito para
    // OTRO día se quedaban en pantalla y se hubieran mandado con el corte
    // de este día si se le daba "Cerrar caja" sin darse cuenta.
    this.expenses.set([]);
    this.finalCount.set(null);
    this.errorMessage.set(null);
    this.saved.set(false);
    this.loadSummary();
  }

  addExpense(): void {
    const description = this.newExpenseDesc().trim();
    const amount = this.newExpenseAmount();
    if (!description || !amount) return;

    this.expenses.update((list) => [...list, { description, amount }]);
    this.newExpenseDesc.set('');
    this.newExpenseAmount.set(null);
  }

  removeExpense(index: number): void {
    this.expenses.update((list) => list.filter((_, i) => i !== index));
  }

  startEditOpening(): void {
    this.openingEditValue.set(this.summary()?.opening_amount ?? null);
    this.editingOpening.set(true);
  }

  cancelEditOpening(): void {
    this.editingOpening.set(false);
  }

  saveOpeningEdit(): void {
    const amount = this.openingEditValue();
    if (amount === null) return;

    this.savingOpeningEdit.set(true);
    const isNew = this.summary()?.opening_amount == null;
    const request = isNew
      ? this.openingsApi.create(amount, this.date())
      : this.openingsApi.update(this.date(), amount);

    request.subscribe({
      next: () => {
        this.savingOpeningEdit.set(false);
        this.editingOpening.set(false);
        this.loadSummary();
      },
      error: (err) => {
        this.savingOpeningEdit.set(false);
        this.errorMessage.set(
          err.error?.errors
            ? Object.values(err.error.errors).flat().join(' ')
            : 'No se pudo guardar el fondo inicial.',
        );
        // eslint-disable-next-line no-console
        console.error('No se pudo guardar el fondo inicial (Cierre de Caja):', err);
      },
    });
  }

  save(): void {
    if (this.summary()?.opening_amount == null) {
      this.errorMessage.set('Este día no tiene fondo inicial registrado — hace falta indicarlo al iniciar sesión.');
      return;
    }
    if (this.finalCount() === null) {
      this.errorMessage.set('Completa el conteo físico final.');
      return;
    }

    this.saving.set(true);
    this.saved.set(false);
    this.errorMessage.set(null);

    const closingDate = this.date();

    this.api
      .create({
        date: closingDate,
        expenses: this.expenses(),
        final_count: this.finalCount()!,
      })
      .subscribe({
        next: () => {
          this.saving.set(false);
          this.saved.set(true);
          this.expenses.set([]);
          this.finalCount.set(null);
          this.loadList();
          this.loadSummary();
          this.downloadDaySales(closingDate);
        },
        error: (err) => {
          this.saving.set(false);
          this.errorMessage.set(
            err.error?.errors
              ? Object.values(err.error.errors).flat().join(' ')
              : 'No se pudo guardar el corte de caja.',
          );
        },
      });
  }

  /** Al cerrar la caja, descarga de una vez el CSV completo del corte (fondo, gastos, diferencia y detalle de ventas). */
  private downloadDaySales(date: string): void {
    this.api.export(date).subscribe((blob) => {
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `corte-caja-${date}.csv`;
      a.click();
      URL.revokeObjectURL(url);
    });
  }

  private loadSummary(): void {
    this.api.summary(this.date()).subscribe((s) => this.summary.set(s));
  }

  private loadList(): void {
    this.loadingList.set(true);
    this.api.list().subscribe((list) => {
      this.list.set(list);
      this.loadingList.set(false);
    });
  }
}
