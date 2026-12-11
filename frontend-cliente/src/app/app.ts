import { Component, effect, inject } from '@angular/core';
import { IonApp, IonRouterOutlet } from '@ionic/angular';
import { Session } from './core/session';
import { Install } from './core/install';
import { applyBrand } from './core/brand';

@Component({
  selector: 'app-root',
  imports: [IonApp, IonRouterOutlet],
  template: '<ion-app><ion-router-outlet></ion-router-outlet></ion-app>',
})
export class App {
  private session = inject(Session);

  constructor() {
    inject(Install); // desde el arranque, para no perder el aviso de "se puede instalar"
    // Aquí y no en cada pantalla: este componente siempre está vivo.
    effect(() => {
      const business = this.session.business();
      applyBrand(business?.primary_color);
      document.title = business?.name ?? 'Mi papelería';
    });
  }
}
