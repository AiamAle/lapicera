import { Component, effect, inject } from '@angular/core';
import { IonApp, IonRouterOutlet } from '@ionic/angular';
import { Auth } from './core/auth';
import { applyBrand } from './core/brand';

@Component({
  selector: 'app-root',
  imports: [IonApp, IonRouterOutlet],
  templateUrl: './app.html',
  styleUrl: './app.scss',
})
export class App {
  private auth = inject(Auth);

  constructor() {
    // Aquí y no en el Shell: este componente siempre está vivo, así que al
    // cerrar sesión también regresa al azul de Lapicera.
    effect(() => applyBrand(this.auth.user()?.business?.primary_color));
  }
}
