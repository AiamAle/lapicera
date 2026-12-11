import { Component, computed, inject } from '@angular/core';
import { Router } from '@angular/router';
import { IonButton, IonContent, IonText } from '@ionic/angular';
import { Auth } from '../../core/auth';

/** Fase 7: la mensualidad del negocio venció. El backend responde 402 a todo hasta que el administrador la renueve. */
@Component({
  selector: 'app-suscripcion',
  imports: [IonContent, IonButton, IonText],
  templateUrl: './suscripcion.html',
  styleUrl: './suscripcion.scss',
})
export class Suscripcion {
  protected auth = inject(Auth);
  private router = inject(Router);

  readonly message = computed(
    () => this.auth.subscriptionNotice() ?? 'Tu suscripción venció. Contáctate con el administrador de Lapicera para renovarla.',
  );

  /** Si ya la renovaron, entra normal; si no, el 402 lo regresa aquí. */
  retry(): void {
    this.auth.subscriptionNotice.set(null);
    this.router.navigateByUrl('/inicio');
  }
}
