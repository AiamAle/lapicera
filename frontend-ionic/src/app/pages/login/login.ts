import { Component, inject, signal } from '@angular/core';
import { ReactiveFormsModule, FormBuilder, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { IonButton, IonContent, IonInput, IonItem, IonText } from '@ionic/angular';
import { Auth } from '../../core/auth';

@Component({
  selector: 'app-login',
  imports: [ReactiveFormsModule, IonContent, IonItem, IonInput, IonButton, IonText],
  templateUrl: './login.html',
  styleUrl: './login.scss',
})
export class Login {
  // inject() en vez de inyección por constructor: un campo de la clase que
  // se inicializa usando otro campo inyectado (fb) necesita que "fb" ya
  // esté asignado en ese momento, y con inject() eso queda garantizado
  // por orden de declaración (a diferencia de los parámetros del
  // constructor, que TypeScript asigna DESPUÉS de correr los
  // inicializadores de campo).
  private fb = inject(FormBuilder);
  private auth = inject(Auth);
  private router = inject(Router);

  readonly loading = signal(false);
  readonly errorMessage = signal<string | null>(null);
  /** Registrar un negocio nuevo (SaaS) en vez de iniciar sesión — mismo formulario con dos campos más. */
  readonly registering = signal(false);

  readonly form = this.fb.group({
    businessName: [''],
    name: [''],
    subscriptionCode: [''],
    username: ['', Validators.required],
    password: ['', Validators.required],
  });

  toggleMode(): void {
    this.registering.update((v) => !v);
    this.errorMessage.set(null);
  }

  submit(): void {
    const registering = this.registering();
    const { businessName, name, subscriptionCode, username, password } = this.form.getRawValue();

    if (this.form.invalid || (registering && (!businessName?.trim() || !name?.trim() || !subscriptionCode?.trim()))) {
      this.form.markAllAsTouched();
      if (registering) this.errorMessage.set('Completa todos los campos.');
      return;
    }
    if (registering && password!.length < 6) {
      this.errorMessage.set('La contraseña debe tener al menos 6 caracteres.');
      return;
    }

    this.loading.set(true);
    this.errorMessage.set(null);

    const request = registering
      ? this.auth.register({
          business_name: businessName!.trim(),
          name: name!.trim(),
          username: username!,
          password: password!,
          subscription_code: subscriptionCode!.trim(),
        })
      : this.auth.login(username!, password!);

    request.subscribe({
      next: () => {
        this.loading.set(false);
        this.router.navigateByUrl('/inicio');
      },
      error: (err) => {
        this.loading.set(false);
        this.errorMessage.set(
          registering && err.status === 422
            ? Object.values(err.error?.errors ?? {}).flat().join(' ') || 'Revisa los datos.'
            : err.status === 422 || err.status === 401
              ? 'Usuario o contraseña incorrectos.'
              : err.status === 429
                ? 'Demasiados intentos. Espera un minuto y vuelve a intentar.'
                : 'No se pudo conectar con el servidor. ¿Está corriendo el backend?',
        );
      },
    });
  }
}
