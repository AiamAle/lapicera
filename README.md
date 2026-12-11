# Sistema POS — Papelería Lapicera

## Estructura

```
lapiz-dorado-pos/
├── 01-requerimientos-y-esquema-fase1.md   ← requerimientos y esquema originales (ver nota abajo)
├── backend/                                ← API Laravel (compartida por las dos apps de abajo)
│   └── README.md                           ← cómo instalar y correr, endpoints, notas de diseño
├── frontend/                               ← Angular — app de PC/escritorio
│   └── README.md                           ← cómo instalar y correr, pantallas, notas de diseño
├── frontend-ionic/                         ← Ionic + Angular — app para celular
│   └── README.md                           ← cómo instalar y correr, qué cambia respecto a frontend/
└── frontend-cliente/                       ← Ionic + Angular — APP de los clientes de cada papelería
    └── README.md                           ← cómo instalar y correr, con qué cuenta se entra
```

`01-requerimientos-y-esquema-fase1.md` tiene el alcance y el esquema
originales de la primera entrega (Fase 1: login/roles, inventario, punto
de venta básico, tickets, ventas/cancelaciones). El sistema creció mucho
desde ese documento — clientes y fidelización, proveedores y compras,
ventas suspendidas, reportes con gráficas, etc. — así que los dos
`README.md` (`backend/` y `frontend/`) son los que mandan sobre el estado
actual; este documento y ese primero ya no reflejan el 100% de lo que hay.

`backend/` es un proyecto Laravel 13 real y completo: migraciones, modelos,
controladores y rutas de API para usuarios/roles, inventario, proveedores y
compras, clientes y promoción de frecuente, punto de venta, ventas
suspendidas, tickets, y cancelaciones con reversión de stock. Falta
`vendor/` (dependencias de Composer) porque este entorno en la nube no
tiene salida a internet hacia packagist.org — se instala con un
`composer install` normal en tu máquina; instrucciones en `backend/README.md`.

`frontend/` es Angular 21 y cubre todas las pantallas: Inicio, Punto de
Venta, Suspendidas, Avisos, Inventario, Consumibles, Alertas, Ventas,
Productos, Clientes, Proveedores, Reportes y Trabajadores, con navegación y
contenido según rol. Falta `node_modules/` por la misma razón de siempre
(se instala con `npm install`, que sí tiene salida a internet).
Instrucciones en `frontend/README.md`.

`frontend-ionic/` es un proyecto **aparte** (Ionic + Angular 21) pensado
para celular: las mismas pantallas, los mismos roles admin/cajero y el
mismo backend, pero con componentes de Ionic (menú lateral tipo app, listas
táctiles, modales nativos) en vez del layout de escritorio. Es un proyecto
independiente a propósito — no comparte `node_modules/` ni build con
`frontend/` — así que uno se puede modificar sin afectar al otro. También
falta `node_modules/` (mismo motivo). Instrucciones y el detalle de qué
cambia respecto a la versión de PC en `frontend-ionic/README.md`.

`frontend-cliente/` es la APP que usan los **clientes** de cada papelería
(fase 5): buscan su papelería o abren su liga, entran con su teléfono,
agendan servicios en horarios libres y consultan su membresía, sus
beneficios y sus visitas — todo con el nombre, logo y color de ese
negocio. Detalle en `frontend-cliente/README.md`.

Fase 6: la APP del cliente recibe **notificaciones push del navegador**
(sin app de tienda) cuando le confirman o cancelan una cita, un día antes
de ella y cuando la papelería manda una promoción desde «Mi negocio». En
Android funcionan desde Chrome; en iPhone (iOS 16.4+) con la APP agregada a
la pantalla de inicio. Configuración en `backend/README.md` y
`frontend-cliente/README.md`.

Fase 7: cada negocio paga **$500 al mes** al administrador de Lapicera. Él
entra con su propia cuenta (`php artisan plataforma:admin`) a un panel donde
genera el **ID de suscripción** cuando le pagan; «¿Negocio nuevo?» pide ese
ID y, si no es válido, dice «ID inválido». Cuando se acaba lo pagado, el
negocio no puede hacer nada hasta que el administrador lo renueve (sus datos
no se borran). Los negocios que ya existían quedan sin vencimiento hasta su
primera renovación. Detalle en `backend/README.md`.

Fase 8: **avisos push también para el personal**, en la APP del negocio (con
«Activar avisos» en el menú). Cuando un cliente aparta una cita desde su APP,
le llega al dueño y al empleado que eligió; al dueño también le llegan los
avisos de sus trabajadores, los productos que llegan a su mínimo o se acaban y
su mensualidad de Lapicera 3 días antes de vencer; al empleado, cada cita suya
una hora antes. Al cliente le llega el saldo que ganó con cada compra (con
membresía) y su membresía 3 días antes de vencer. En la APP de PC, las citas
nuevas de clientes salen como notificación en pantalla.

## Cómo correr todo junto

1. `backend/`: `composer install && ... && php artisan serve` (detalle en su README) → puerto 8000.
   Si ya lo tenías corriendo de antes, ve la sección "Si ya tenías el
   backend corriendo (actualización)" en `backend/README.md` — hay tablas
   nuevas y un cambio importante en cómo se cobra el IVA.
2. `frontend/` (PC): `npm install && npm start` → puerto 4200, ya apuntando al backend.
3. `frontend-ionic/` (celular, opcional): `npm install && npm start` → puerto 8100 por defecto.
   Ver `frontend-ionic/README.md` para cómo probarla desde un celular real
   en la misma red.
4. `frontend-cliente/` (APP del cliente, opcional): `npm install && npm start` → puerto 8200. La liga
   de cada papelería sale en «Mi negocio» (ej. `http://localhost:8200/n/1`). Las notificaciones
   necesitan el build de producción (ver su README).
5. Recordatorios y avisos automáticos (citas, vencimientos): `php artisan schedule:work` en `backend/` (el `.bat` ya lo abre).
6. Entra con `admin` / `admin123` (ve todo) o `cajero1` / `cajero123` (ventas y suspendidas) — mismo login en las dos apps del negocio.
7. Tu cuenta de administrador de Lapicera: `php artisan plataforma:admin` en `backend/`; con ella entras al panel de suscripciones desde el mismo login.

## Probar en el celular (PWA en Firebase + backend con ngrok)

Las dos APPs de Ionic (`frontend-ionic/` y `frontend-cliente/`) ya son PWA: traen
service worker, manifest e íconos, y cada una tiene su `firebase.json` para
Firebase Hosting. No hace falta correr `ng add @angular/pwa`.

1. Backend: `php artisan serve --port=8080` y, en otra terminal,
   `ngrok http 127.0.0.1:8080 --url=reenact-icy-uncharted.ngrok-free.dev` (con el
   `127.0.0.1`: en Mac, `localhost` apunta a otra dirección y ngrok responde 502). Esa URL (con `/api`)
   ya está en el `config.ts` de las tres APPs; si cambia, cámbiala ahí.
2. Crea dos proyectos en https://console.firebase.google.com: uno para la APP del
   negocio y otro para la del cliente. Cada uno queda en `https://<id-del-proyecto>.web.app`.
3. En `frontend-ionic/src/app/core/config.ts` pon en `CLIENT_APP_URL` la dirección
   `.web.app` del proyecto de la APP del cliente.
4. Una sola vez en la computadora: `npm install -g firebase-tools` y `firebase login`.
5. En `frontend-cliente/` y luego en `frontend-ionic/`: `npm install` (si es carpeta nueva),
   `npm run build`, `firebase use --add` (eliges el proyecto de esa APP) y
   `firebase deploy --only hosting`.
6. En `backend/.env` agrega las dos direcciones `.web.app` a `CORS_ALLOWED_ORIGINS`,
   corre `php artisan config:clear` y reinicia el backend.
7. En el celular abre la dirección `.web.app` e instálala: en Android, menú ⋮ →
   «Instalar app»; en iPhone, Compartir → «Agregar a inicio». Las notificaciones se
   activan desde el Inicio de la APP del cliente y, en la APP del negocio, con
   «Activar avisos» en el menú (abajo, junto a «Cerrar sesión»).

Con ngrok gratis, los logos y las fotos de productos no cargan (la imagen no puede
mandar el encabezado que salta el aviso de ngrok); todo lo demás sí funciona.

## Qué cubre el sistema hoy

Login con roles (Inicio y menú diferenciados por rol), inventario con
categorías/departamentos y proveedor, escaneo por código de barras, punto
de venta **sin IVA desglosado al cliente** (ver el porqué en
`backend/README.md`), saldo de cliente frecuente (con membresía, cada compra
gana al instante la mitad de su descuento, aplicable como descuento en el
ticket), ventas suspendidas
(recuperables desde cualquier caja), ticket con vista previa e impresión
de doble copia real (cliente + negocio en el mismo trabajo de impresión),
historial de ventas con columna de cliente, cancelación con reversión
automática de inventario y de promoción, alertas de stock con
reabastecimiento rápido, CRUD de productos con tasa de IVA por producto,
ventana dedicada de Consumibles/Calcetería con ranking de más vendidos,
módulo de Proveedores con registro de compras y reporte mensual/anual por
tasa de IVA (16%/0%), pantalla de Reportes con gráficas (ventas,
métodos de pago, más vendidos, compras por proveedor), avisos de
trabajadores (observaciones del turno y artículos solicitados, visibles
para el admin con el nombre de quién los reportó; el admin también puede
dejar avisos para todos, ej. "limpiar el mostrador", que sí ve el cajero),
ranking de más vendidos también en Inventario (además de Consumibles),
fotos de producto
(visibles en Productos, Alertas, Inventario, Consumibles y el buscador del
POS), ticket con el logo de la papelería y botón de reimprimir, y
administración de trabajadores (alta, edición, baja/reactivación).

## Fuera de alcance

La tienda en línea / venta por internet **no** está incluida a propósito:
Ale la construye por su cuenta; este sistema cubre todo lo que pidió
*dentro* del punto de venta físico.
