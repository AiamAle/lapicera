import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import {
  IonButton,
  IonContent,
  IonInput,
  IonItem,
  IonLabel,
  IonSegment,
  IonSegmentButton,
  IonSpinner,
  IonText,
} from '@ionic/angular';
import { API_URL } from '../../core/config';
import { errorText } from '../../core/errors';
import { Session } from '../../core/session';
import { Businesses } from '../../services/businesses';
import { Business } from '../../models/business';

/**
 * La liga de cada papelería (/n/:id, CU-06): la APP ya con su nombre, logo y
 * color, para iniciar sesión o crear cuenta. Su sesión queda dentro de ese
 * negocio y solo ve lo de ahí.
 */
@Component({
  selector: 'app-entrar',
  imports: [
    FormsModule,
    RouterLink,
    IonContent,
    IonSegment,
    IonSegmentButton,
    IonLabel,
    IonItem,
    IonInput,
    IonButton,
    IonText,
    IonSpinner,
  ],
  templateUrl: './entrar.html',
  styleUrl: './entrar.scss',
})
export class Entrar implements OnInit {
  private route = inject(ActivatedRoute);
  private router = inject(Router);
  private api = inject(Businesses);
  private session = inject(Session);

  protected readonly apiUrl = API_URL;
  readonly business = signal<Business | null>(null);
  readonly notFound = signal(false);
  readonly mode = signal<'entrar' | 'registro'>('entrar');
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);

  readonly login = signal('');
  readonly password = signal('');
  readonly name = signal('');
  readonly phone = signal('');
  readonly email = signal('');

  ngOnInit(): void {
    const id = Number(this.route.snapshot.paramMap.get('id'));
    if (this.session.isLoggedIn() && this.session.profile()?.business.id === id) {
      this.router.navigateByUrl('/inicio', { replaceUrl: true });
      return;
    }

    this.api.get(id).subscribe({
      next: (business) => {
        this.business.set(business);
        this.session.view(business);
      },
      error: () => this.notFound.set(true),
    });
  }

  setMode(mode: 'entrar' | 'registro'): void {
    this.mode.set(mode);
    this.error.set(null);
  }

  submit(): void {
    const business = this.business();
    if (!business || this.saving()) return;

    const registering = this.mode() === 'registro';
    const missing = registering ? !this.name().trim() || !this.phone().trim() : !this.login().trim();
    if (missing || !this.password()) {
      this.error.set('Completa todos los campos.');
      return;
    }

    this.saving.set(true);
    this.error.set(null);

    const request = registering
      ? this.session.register({
          business_id: business.id,
          name: this.name().trim(),
          phone: this.phone().trim(),
          email: this.email().trim() || null,
          password: this.password(),
        })
      : this.session.login(business.id, this.login().trim(), this.password());

    request.subscribe({
      next: () => {
        this.saving.set(false);
        this.router.navigateByUrl('/inicio', { replaceUrl: true });
      },
      error: (err) => {
        this.saving.set(false);
        this.error.set(errorText(err, 'No se pudo entrar. Intenta de nuevo.'));
      },
    });
  }
}
