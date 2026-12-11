import { Component, inject, signal } from '@angular/core';
import { takeUntilDestroyed, toObservable } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import {
  IonContent,
  IonHeader,
  IonItem,
  IonLabel,
  IonList,
  IonSearchbar,
  IonSpinner,
  IonText,
  IonTitle,
  IonToolbar,
} from '@ionic/angular';
import { catchError, of, switchMap } from 'rxjs';
import { API_URL } from '../../core/config';
import { Businesses } from '../../services/businesses';
import { Business } from '../../models/business';

/** Catálogo de papelerías (requerimiento B1, CU-06 paso 1): se busca por nombre y se entra a su APP. */
@Component({
  selector: 'app-catalogo',
  imports: [RouterLink, IonHeader, IonToolbar, IonTitle, IonContent, IonSearchbar, IonList, IonItem, IonLabel, IonSpinner, IonText],
  templateUrl: './catalogo.html',
  styleUrl: './catalogo.scss',
})
export class Catalogo {
  private api = inject(Businesses);

  protected readonly apiUrl = API_URL;
  readonly term = signal('');
  readonly results = signal<Business[]>([]);
  readonly loading = signal(true);
  readonly error = signal(false);

  constructor() {
    // switchMap: si se sigue escribiendo, solo cuenta la respuesta de la última búsqueda.
    toObservable(this.term)
      .pipe(
        switchMap((term) => {
          this.loading.set(true);
          return this.api.search(term.trim()).pipe(catchError(() => of(null)));
        }),
        takeUntilDestroyed(),
      )
      .subscribe((list) => {
        this.loading.set(false);
        this.error.set(list === null);
        this.results.set(list ?? []);
      });
  }
}
