import { Component, OnInit, inject } from '@angular/core';
import { IonIcon, IonLabel, IonTabBar, IonTabButton, IonTabs } from '@ionic/angular';
import { addIcons } from 'ionicons';
import { calendarOutline, homeOutline, ribbonOutline } from 'ionicons/icons';
import { Push } from '../../core/push';
import { Session } from '../../core/session';

addIcons({ 'home-outline': homeOutline, 'calendar-outline': calendarOutline, 'ribbon-outline': ribbonOutline });

/** Las tres pestañas de la APP con sesión: Inicio, Agendar y Mi membresía. */
@Component({
  selector: 'app-tabs',
  imports: [IonTabs, IonTabBar, IonTabButton, IonIcon, IonLabel],
  templateUrl: './tabs.html',
})
export class Tabs implements OnInit {
  private session = inject(Session);
  private push = inject(Push);

  ngOnInit(): void {
    // Nombre, logo y color de la papelería al día (la sesión guardada puede ser de antes de un cambio).
    this.session.refresh();
    this.push.sync();
  }
}
