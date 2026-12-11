# Lapicera — app para celular (Ionic + Angular)

Esta carpeta es una app **separada** de `frontend/` (la de PC) — mismo
backend, mismos roles (admin/cajero), mismas 14 pantallas, pero armada con
componentes de Ionic (menú lateral tipo app, listas y formularios táctiles,
modales nativos) en vez del layout de escritorio. Es un proyecto de Angular
CLI independiente a propósito: no comparte `node_modules/` ni build con
`frontend/`, así que se puede instalar, correr y modificar sin tocar la app
de PC para nada.

## Instalar y correr

```
npm install
npm start          # → http://localhost:8100
```

Necesita el backend corriendo en `http://localhost:8000` (ver
`backend/README.md`). Entra con `admin` / `admin123` (ve todo) o
`cajero1` / `cajero123` (Punto de Venta, Suspendidas, Ventas, Inventario,
Avisos y Cierre de Caja).

En el navegador de la compu se ve y funciona igual que en un celular real
(el layout responde al ancho de pantalla) — no hace falta un celular a la
mano para probarla mientras se desarrolla.

## Probarla desde un celular real

Por default el backend y el dev server solo escuchan en `localhost`, que
desde el navegador de un celular en la misma red no es alcanzable (para el
celular, "localhost" es el celular mismo). Dos cambios:

1. Corre el dev server escuchando en la red, no solo en la compu:
   ```
   npm start -- --host 0.0.0.0
   ```
2. Cambia la URL del backend en
   `src/app/core/config.ts` (`API_URL`) de `http://localhost:8000/api` a
   `http://<IP-de-tu-compu-en-la-red>:8000/api` (revisa tu IP con
   `ipconfig`/`ifconfig`), y levanta el backend con
   `php artisan serve --host=0.0.0.0` para que también escuche en la red.

Con eso, desde el celular (conectado al mismo WiFi) entras a
`http://<IP-de-tu-compu>:8100`. Si el backend rechaza las peticiones desde
esa IP, revisa `backend/config/cors.php`.

## Instalable como PWA (recomendado si la publicas en Firebase Hosting)

El proyecto ya trae `@angular/pwa` configurado: service worker + manifest +
íconos con el logo de Lapicera en los 8 tamaños que pide. **No hace falta
ningún flag especial** — un build de producción normal ya lo incluye:

```
npm run build          # (o: ng build --configuration production)
```

Vas a ver `ngsw-worker.js`, `ngsw.json` y `manifest.webmanifest` dentro de
`dist/frontend-ionic/browser/` — eso es lo que subes a Firebase Hosting.
Con HTTPS (que Firebase Hosting ya da por default), el navegador del
celular va a ofrecer "Agregar a pantalla de inicio" solo, y queda como una
app instalable de verdad (ícono propio, sin barra de navegador, funciona
offline para lo que ya se cargó antes).

**Avisos push (fase 8):** con la APP publicada (HTTPS) y el backend con sus
llaves VAPID, en el menú aparece «Activar avisos» (abajo, junto a «Cerrar
sesión»). Al dueño le llegan las citas que apartan los clientes, los avisos
de sus trabajadores, los productos por agotarse y su mensualidad por vencer;
al empleado, las citas que eligieron con él y cada cita suya una hora antes.
En iPhone (iOS 16.4 o más) primero hay que agregar la APP a la pantalla de
inicio. Si alguien no los activa, las citas nuevas de clientes le salen como
notificación dentro de la APP mientras la tenga abierta.

**Ojo con `ionic build`:** si tienes el Ionic CLI instalado (`npm i -g
@ionic/cli`), NO uses `ionic build` — falla con "Project 'app' does not
exist" porque el CLI de Ionic asume que el proyecto de Angular se llama
"app", y aquí se llama `frontend-ionic` (para que coincida con el nombre de
la carpeta). Usa `npm run build` / `ng build` directamente — hacen
exactamente lo mismo, sin ese problema, y ya incluyen el service worker
como se explicó arriba.

## De "instalable como PWA" a app nativa de verdad (Android/iOS)

Aparte de la PWA, este proyecto también está listo para Capacitor (así es
como Ionic empaqueta una app nativa real que se sube a Play Store/App
Store) — `capacitor.config.ts` y las dependencias
`@capacitor/core`/`@capacitor/cli` ya están, pero **no** se generó el
proyecto nativo (`android/`/`ios/`) ni un `.apk`/`.ipa` en este entorno: eso
necesita Android Studio (Android) o Xcode (iOS, solo Mac) instalados en tu
propia compu — este entorno en la nube no los tiene. Cuando quieras el
instalable nativo real:

```
ng build                        # genera dist/frontend-ionic/browser
npx cap add android             # (o ios) — genera el proyecto nativo una vez
npx cap sync                    # copia el build web al proyecto nativo
npx cap open android            # abre Android Studio para compilar/firmar
```

Para la mayoría de los casos la PWA de arriba ya cubre "instalable en el
celular" sin necesitar Android Studio/Xcode ni pasar por las tiendas de
apps.

## Diseño

El estilo general vive en `src/styles.scss`: barra con el color del negocio,
listas como tarjetas blancas, campos con su recuadro, botones y selectores. Así
todas las pantallas se ven igual sin repetirlo en cada una, con el mismo
lenguaje que la APP del cliente. Lo propio de cada pantalla sigue en su `.scss`.

## Qué es distinto respecto a `frontend/` (PC)

La lógica de negocio (qué se calcula, qué reglas de admin/cajero aplican,
qué se le manda al backend) es la misma — se portó tal cual. Lo que cambia
es cómo se dibuja: menú lateral colapsable en vez de sidebar fija, listas
táctiles en vez de tablas anchas, `ion-modal` en vez de ventanas emergentes
caseras, etc. Si más adelante agregas una pantalla nueva aquí,
`CONVENTIONS.md` (en esta misma carpeta) documenta el patrón que siguen las
14 pantallas actuales — component standalone, imports de
`@ionic/angular`, registro de íconos con `addIcons`, mapeo de patrones de
PC a componentes de Ionic — para que la nueva quede consistente con el
resto.
