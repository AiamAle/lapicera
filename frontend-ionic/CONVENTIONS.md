# Convenciones — frontend-ionic

Guía para portar cada pantalla de `frontend/` (Angular puro, PC) a
`frontend-ionic/` (Ionic + Angular, móvil). Es un **port de UI**, no una
reescritura: la lógica de negocio (signals, cálculos, llamadas a servicios,
validaciones, reglas de admin/cajero) se copia tal cual. Lo único que cambia
es cómo se dibuja.

Ya construidos como referencia — ábrelos antes de empezar:

- `src/app/layout/shell/shell.ts` / `.html` / `.scss` — menú lateral
  (`ion-split-pane` + `ion-menu`), modal controlado (`ion-modal`), toasts
  nativos (`ToastController`), registro de íconos.
- `src/app/pages/login/login.ts` / `.html` / `.scss` — formulario simple con
  `ReactiveFormsModule` + `ion-input`.
- `src/app/pages/pos/pos.ts` / `.html` / `.scss` — la pantalla más compleja:
  búsqueda (`ion-searchbar`), listas (`ion-list`/`ion-item`), selector de
  método de pago (`ion-segment`), modal de formulario, barra de acciones fija
  (`ion-footer`).

## Qué NO cambiar

- Los signals, `computed()`, métodos, validaciones y llamadas a
  `services/*.ts` se copian **verbatim** desde el `.ts` de la versión PC
  (`frontend/src/app/pages/<pagina>/<pagina>.ts`). No inventes reglas nuevas
  ni "mejores" una validación existente.
- Los checks de rol (`auth.isAdmin()`) que ya existan dentro de la página se
  preservan exactamente igual. Las rutas admin-only ya están protegidas en
  `app.routes.ts` (`roleGuard` + `data: { roles: ['admin'] }`) — eso no hay
  que repetirlo, pero si la página PC hace algo condicional *dentro* de sí
  misma según el rol (no solo "quién puede entrar"), eso sí se copia.
- Nombres de archivo, nombre de clase exportada y selector: **igual que en
  PC**. `app.routes.ts` ya está escrito esperando exactamente estos nombres:

  | Carpeta         | Archivo               | Clase exportada |
  |-----------------|------------------------|------------------|
  | `inicio`        | `inicio.ts`            | `Inicio`         |
  | `ventas`        | `ventas.ts`            | `Ventas`         |
  | `inventario`    | `inventario.ts`        | `Inventario`     |
  | `consumibles`   | `consumibles.ts`       | `Consumibles`    |
  | `alertas`       | `alertas.ts`           | `Alertas`        |
  | `cierre-caja`   | `cierre-caja.ts`       | `CierreCaja`     |
  | `productos`     | `productos.ts`         | `Productos`      |
  | `clientes`      | `clientes.ts`          | `Clientes`       |
  | `proveedores`   | `proveedores.ts`       | `Proveedores`    |
  | `reportes`      | `reportes.ts`          | `Reportes`       |
  | `trabajadores`  | `trabajadores.ts`      | `Trabajadores`   |
  | `suspendidas`   | `suspendidas.ts`       | `Suspendidas`    |
  | `avisos`        | `avisos.ts`            | `Avisos`         |

  Selector: `app-<carpeta>` (p. ej. `app-cierre-caja`). Cada página vive en
  `src/app/pages/<carpeta>/` con sus tres archivos `.ts`/`.html`/`.scss`.

## Qué SÍ cambia (mecánica de Angular → Ionic)

- Sigue habiendo componentes standalone (sin `standalone: true` explícito,
  ya es el default), signals, `inject()`, control flow moderno (`@if`,
  `@for`, `@else` — nunca `*ngIf`/`*ngFor`).
- Todos los componentes de Ionic se importan desde `@ionic/angular/standalone`
  (nunca `IonicModule` ni `@ionic/angular` a secas) y se listan en el array
  `imports` del `@Component`. **Si usas una etiqueta `<ion-x>` en el HTML y
  no la agregaste a `imports`, el build falla** — es el error más común, se
  encontró y se corrigió uno así en `shell.ts` durante la construcción de
  este proyecto. Revisa tu propio archivo antes de darlo por terminado.
- Íconos: se registran una sola vez a nivel de módulo (fuera de la clase) con
  `addIcons`, y se referencian por nombre de string en el template:

  ```ts
  import { addIcons } from 'ionicons';
  import { pricetagOutline, trashOutline } from 'ionicons/icons';

  addIcons({ 'pricetag-outline': pricetagOutline, 'trash-outline': trashOutline });
  ```
  ```html
  <ion-icon name="pricetag-outline"></ion-icon>
  ```
  Usa siempre la variante `-outline` para mantener consistencia visual con
  Shell/POS. Busca el nombre exacto del ícono en la librería `ionicons` (no
  inventes nombres).

- Eventos de Ionic traen el valor en `$event.detail...`, no en
  `$event.target.value`:
  - `ion-input`/`ion-searchbar` (`ionInput`): `$event.detail.value` (tipo
    `string | null | undefined` — usa `?? ''` o convierte con `+valor`).
  - `ion-checkbox`/`ion-toggle` (`ionChange`): `$event.detail.checked`.
  - `ion-select`/`ion-segment` (`ionChange`): `$event.detail.value` — si el
    método destino espera un tipo literal específico (p. ej. un union type
    como `'admin' | 'cajero'`) y no un `string` genérico, envuelve con
    `$any(...)` para evitar un error de tipos en el template, igual que ya
    se hace en `pos.html` con el segmento de método de pago. Es el mismo
    recurso que la versión PC ya usa (`$any($event.target).value`).

## Mapeo de patrones PC → Ionic

| En `frontend/` (PC)                         | En `frontend-ionic/`                                                  |
|----------------------------------------------|-------------------------------------------------------------------------|
| `<div class="card">` con box-shadow a mano   | `<ion-content class="ion-padding">` o `<ion-list>` (Ionic ya trae estilo) |
| Filas de lista `<ul><li>`                     | `<ion-list><ion-item>` (+ `<ion-label>` para título/subtítulo)          |
| `<input>` / `<select>` con `<label>` a mano  | `<ion-item><ion-input label="…" labelPlacement="floating">` / `<ion-select><ion-select-option>` |
| `<button>` normal                             | `<ion-button>` (`fill="outline"`/`"clear"`, `color="danger"` para acciones destructivas como "Desactivar") |
| `.badge.suficiente/.bajo/.agotado` (spans)   | `<ion-badge color="success/warning/danger">`                            |
| `.tabs` (fila de botones tipo pestaña, ver Proveedores) | `<ion-segment>` + `<ion-segment-button>`                     |
| `.modal-backdrop`/`.modal-card` a mano       | `<ion-modal [isOpen]="signal()">` con `<ng-template>` adentro (ver Shell) |
| `<table>` de datos (reportes, líneas de compra) | Se deja como `<table>` normal — Ionic no tiene componente de tabla — pero envuelta en `<div class="table-scroll">` con `overflow-x:auto` en el scss, para que no rompa el layout en pantallas angostas |
| Texto de error/success (`.error`/`.success`) | Párrafo simple con clase propia, o `<ion-text color="danger">` |
| Subir foto (`<input type="file">`, ver Productos) | Se deja `<input type="file">` nativo (oculto) disparado por un `<ion-button>` — Ionic no tiene un widget de carga de archivos propio |

## SCSS

Ionic ya trae la mayoría del look (tarjetas, espaciado, tipografía). El
`.scss` de cada página en `frontend-ionic/` debería ser mucho más corto que
su equivalente en PC — solo lo que Ionic no resuelve solo (layouts flex
propios, el wrapper `overflow-x` de las tablas, algún color de estado
puntual). No copies el `.scss` de PC.

## Al terminar cada página

No hace falta correr `ng build` tú mismo (se corre una sola vez al final,
sobre todo el proyecto). Sí revisa a ojo: que el array `imports` del
`@Component` incluya cada etiqueta `ion-*` usada en el `.html`, y que los
nombres de archivo/clase coincidan exactamente con la tabla de arriba.
