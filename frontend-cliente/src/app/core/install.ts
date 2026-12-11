import { Injectable, signal } from '@angular/core';

/** El aviso de Chrome/Android de que la APP se puede instalar; no viene en los tipos de TypeScript. */
interface BeforeInstallPromptEvent extends Event {
  prompt(): Promise<void>;
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

/**
 * Ofrecer instalar la APP en la pantalla de inicio (CU-06, paso 6). Android
 * y Chrome avisan con "beforeinstallprompt"; el iPhone no tiene ese aviso,
 * ahí solo se explica cómo agregarla desde Compartir. Se crea al arrancar
 * (ver App) para no perder el aviso, que llega en cuanto carga la página.
 */
@Injectable({
  providedIn: 'root',
})
export class Install {
  private deferred: BeforeInstallPromptEvent | null = null;

  readonly canInstall = signal(false);
  readonly installed = signal(
    matchMedia('(display-mode: standalone)').matches || (navigator as { standalone?: boolean }).standalone === true,
  );
  readonly isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);

  constructor() {
    window.addEventListener('beforeinstallprompt', (event) => {
      event.preventDefault();
      this.deferred = event as BeforeInstallPromptEvent;
      this.canInstall.set(true);
    });
    window.addEventListener('appinstalled', () => {
      this.deferred = null;
      this.canInstall.set(false);
      this.installed.set(true);
    });
  }

  async install(): Promise<void> {
    if (!this.deferred) return;
    await this.deferred.prompt();
    const { outcome } = await this.deferred.userChoice;
    this.deferred = null;
    this.canInstall.set(false);
    if (outcome === 'accepted') this.installed.set(true);
  }
}
