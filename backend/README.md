# POS Lapicera — Backend

API de Laravel 13 para el sistema de punto de venta. Cubre: usuarios y
roles, inventario con categorías/proveedores, punto de venta con IVA
desglosado en el carrito y el ticket, historial de ventas y cancelaciones
con reversión automática de stock,
clientes frecuentes con promoción, proveedores y compras con reporte de
IVA, ventas suspendidas, trabajadores, avisos entre trabajadores, ranking
de vendedores, exportación de ventas a CSV/Excel, y cierre de caja. El
detalle de requerimientos y el esquema de base de datos originales están
en
`../01-requerimientos-y-esquema-fase1.md` (algunas cosas evolucionaron
desde ese documento inicial — este README manda sobre el estado actual).

## Importante: instala las dependencias tú (composer install)

Este proyecto se generó en un entorno en la nube que **no tiene acceso a
packagist.org** (el registro de paquetes de PHP), así que la carpeta
`vendor/` no viene incluida — eso es, de hecho, lo normal en cualquier
proyecto Laravel (nunca se sube `vendor/` a un repositorio). El código
(migraciones, modelos, controladores, `composer.json`) está completo y
listo; solo falta que tu máquina, con internet normal, descargue las
dependencias.

## Si ya tenías el backend corriendo (actualización)

**Fase 8 (avisos push al personal):**

```bash
php artisan migrate   # celulares del personal y las marcas para no repetir avisos
```

Deja corriendo `php artisan schedule:work`, como para los recordatorios de
la fase 6: ahora también manda cada 5 minutos el recordatorio al empleado una
hora antes de su cita y, cada hora de 9:00 a 20:00, los avisos de membresía y
de mensualidad por vencer. Usa las mismas llaves VAPID de la fase 6: no
corras `webpush:keys` otra vez, o los celulares que ya activaron los avisos
dejan de recibirlos. Vuelve a publicar las dos APPs de Ionic (`npm run build`
y `firebase deploy --only hosting`). Prueba:
`tests/Feature/StaffNotificationsTest.php`.

**Fase 7 (suscripción de los negocios):**

```bash
php artisan migrate            # vencimiento de cada negocio y la tabla de IDs/cobros
php artisan plataforma:admin   # crea TU cuenta de administrador de Lapicera (usuario y contraseña)
```

Entra con esa cuenta en el login de siempre (PC o celular) y verás el panel
del administrador: ahí generas el ID cuando un tendero te paga ($500 al mes;
se cambia con `PLATFORM_MONTHLY_PRICE` en el `.env`) y renuevas a los que ya
existen. «¿Negocio nuevo?» ahora pide ese ID; si no existe o ya se usó, dice
«ID inválido». Al vencer, el negocio no puede hacer nada (sale «Contáctate
con el administrador de Lapicera para renovarla») y su papelería deja de
verse en la APP del cliente; al renovar, todo sigue como estaba. **Los
negocios que ya tenías quedan sin vencimiento** hasta que los renueves por
primera vez desde el panel. Prueba: `tests/Feature/SubscriptionTest.php`.

**Fase 6 (notificaciones push y saldo al instante):**

```bash
php artisan migrate        # avisos push, promociones y el saldo nuevo de cliente frecuente
php artisan webpush:keys   # imprime VAPID_PUBLIC_KEY y VAPID_PRIVATE_KEY: pégalas en tu .env
```

En el `.env` pon también `VAPID_SUBJECT=mailto:tu-correo` (Apple lo pide para
los avisos al iPhone). Los recordatorios de un día antes los manda
`php artisan schedule:work` (corre cada hora; `iniciar-lapicera.bat` ya lo
abre en su propia ventana). Sin llaves VAPID todo sigue funcionando, solo
no salen los avisos. El saldo de cliente frecuente ahora se gana al
instante: la mitad del descuento de la membresía en cada compra; el
`migrate` lo recalcula para las ventas que ya tenías. Pruebas:
`tests/Feature/PushNotificationTest.php` y `tests/Feature/LoyaltyTest.php`.

**Fase 5 (APP del cliente):** con reemplazar los archivos y correr
`php artisan migrate` basta — agrega `email` y `password` (opcionales) a
`customers`, sin tocar tus datos. No hace falta editar el `.env`: el CORS ya
acepta cualquier puerto de `localhost`, incluido el de la APP del cliente
(8200). La prueba de esta fase es `tests/Feature/ClientAppTest.php`
(`php artisan test`).

Esta versión agrega varias tablas nuevas (clientes, compras, ventas
suspendidas, avisos de trabajadores, cierres de caja y fondos de apertura),
quita el IVA del Punto de Venta (ver más abajo por qué), y agrega fotos de
producto. Con tu proyecto ya instalado, solo hace falta:

```bash
php artisan migrate       # agrega las tablas/columnas nuevas, no borra tus datos
composer dump-autoload    # para que Composer detecte los controladores nuevos
php artisan serve
```

No uses `migrate:fresh` ni `migrate:refresh` — borrarían tus productos y
ventas ya cargados. `php artisan migrate` solo aplica lo nuevo.

Si el modal de "¿Con cuánto se abrió la caja hoy?" nunca aparece al entrar
(ni como admin ni como cajero), es casi seguro que falta correr este
`migrate` — sin las tablas `cash_openings`/`cash_closings`, la consulta
que hace el sistema al entrar falla y, aunque el frontend ya avisa mejor
de este tipo de error, el modal solo puede aparecer si el backend logra
responder. Corre `php artisan migrate` y confirma que no haya errores en
la consola.

Esta versión también agrega `2026_08_15_000017_add_report_query_indexes.php`
(índices para que Reportes/Top Vendedores carguen más rápido — ver "Notas
de diseño" más abajo). Es solo un `CREATE INDEX` por columna, no toca
datos ni tarda más que un instante, así que va incluida en el mismo
`php artisan migrate` de arriba, sin pasos aparte.

Esta versión también corrige la zona horaria (antes usaba `UTC`, ahora
`America/Mexico_City` — ver "Notas de diseño" más abajo). El arreglo está
en `config/app.php`, así que aplica solo con reemplazar tus archivos, sin
tocar tu `.env`. Eso sí: ventas o cortes de caja que ya se guardaron antes
de este cambio quedaron con la fecha vieja (adelantada) y no se corrigen
solos — si alguno se ve con la fecha equivocada, es de antes del arreglo.

Si quieres ver los datos de ejemplo nuevos (un cliente frecuente con
promoción ya acumulada, y un par de compras a proveedores), corre además:

```bash
php artisan db:seed --class=CustomerSeeder
php artisan db:seed --class=PurchaseSeeder
```

Esto es opcional y no afecta tus datos reales — nada más agrega registros
de ejemplo nuevos (no toca lo que ya tenías).

### El IVA sí aparece en el Punto de Venta y el ticket (de nuevo)

Esto cambió dos veces. Primero se quitó: el IVA no se cobraba desglosado
al cliente en el mostrador, y la tasa de cada producto (16% o 0%, se
configura en Productos) quedó usándose solo del lado de **Compras a
proveedores**, para el reporte de cuánto se le compró a cada proveedor con
cada tasa. Después, a petición de Ale otra vez, se volvió a agregar al
Punto de Venta — pero como desglose informativo, no como cargo extra:

- Los precios de venta siguen siendo los mismos de siempre — el cliente
  paga exactamente lo mismo que antes de este cambio. El IVA no se suma
  aparte: el precio ya lo trae incluido, esto solo lo desglosa.
- El carrito (antes de cobrar) y el ticket (impreso) ahora muestran cuánto
  de ese precio ya es IVA, nada más para los productos que tienen una tasa
  mayor a 0% en Productos. Un producto con tasa 0% (ej. libros) nunca
  muestra nada de IVA ahí — eso no cambió.
- Por dentro: `sales.tax_total` y las columnas nuevas
  `sale_items.tax_rate`/`tax_amount` (migración
  `2026_08_15_000018_add_tax_to_sale_items_table.php`) ya no están fijas
  en 0 como antes — se calculan de verdad, pero solo se restan del precio
  para mostrarlas, nunca se suman aparte del total.

**Si ya actualizaste el backend y el ticket sigue sin mostrar IVA:** corre
`php artisan migrate` (agrega las columnas nuevas de arriba — sin ellas
Laravel no tiene dónde guardar el desglose) y revisa en Productos que el
producto que vendiste de verdad tenga IVA en 16% y no en 0%.

## Puesta en marcha (instalación nueva)

```bash
composer install

cp .env.example .env
php artisan key:generate

# El .env ya viene configurado para SQLite. Solo falta crear el archivo:
touch database/database.sqlite

php artisan migrate --seed
php artisan plataforma:admin   # tu cuenta de administrador de Lapicera (genera los IDs de suscripción)

php artisan serve
# La API queda en http://localhost:8000
```

### Si `composer install` se queja de "bootstrap/cache" o "storage" no escribibles

Esto puede pasar si `bootstrap/cache/` o alguna subcarpeta de `storage/`
no llegó vacía-pero-presente al descomprimir el zip (algunos zips no
preservan bien las carpetas vacías entre sistemas operativos). Se arregla
con:

```bash
mkdir -p bootstrap/cache storage/app/public storage/app/private \
  storage/framework/cache/data storage/framework/sessions \
  storage/framework/testing storage/framework/views storage/logs
chmod -R 775 bootstrap/cache storage
```

Y luego vuelve a correr `composer install` (o si ya había terminado de
instalar, solo `php artisan package:discover`).

## Usuarios de prueba (creados por el seeder)

| Usuario | Contraseña | Rol |
|---|---|---|
| `admin` | `admin123` | admin (acceso total) |
| `cajero1` | `cajero123` | cajero (solo ventas) |

Cámbialas antes de usar el sistema con datos reales. El negocio del seeder
no tiene vencimiento. El administrador de Lapicera no lo crea el seeder: se
crea con `php artisan plataforma:admin` (fase 7).

Con `CustomerSeeder` corrido, también existe el cliente **Juan Ontiveros**
(`CLI-0001`) con compras de ejemplo. Para probar el saldo de cliente
frecuente, asígnale una membresía y cóbrale en el Punto de Venta: con un
plan del 10% gana el 5% de cada compra, al instante.

## Endpoints principales

Todos bajo `/api`. Los que requieren sesión llevan el header
`Authorization: Bearer {token}` que devuelve `/login`.

| Método | Ruta | Rol | Qué hace |
|---|---|---|---|
| POST | `/login` | público | `{ username, password }` → `{ token, user }` |
| POST | `/logout` | cualquiera | Revoca el token actual |
| GET | `/me` | cualquiera | Datos del usuario autenticado |
| GET | `/categories?department=consumibles` | cualquiera | Lista/filtra categorías |
| GET | `/products?search=&category_id=&department=&status=` | cualquiera | Busca productos (para el POS, Inventario, Consumibles) |
| GET | `/products/barcode/{barcode}` | cualquiera | Búsqueda exacta por código de barras (escáner) |
| GET | `/products/alerts` | cualquiera | Productos con stock bajo/agotado |
| GET | `/products/best-sellers?department=&limit=` | cualquiera | Más vendidos (Consumibles, Reportes) |
| POST/PUT/DELETE | `/products` | **admin** | Alta/edición/baja de productos. `PUT` acepta updates parciales. Incluye `tax_rate` (0.16 o 0, se usa en Compras) |
| POST | `/products/{id}/photo` | **admin** | Sube/reemplaza la foto (`multipart/form-data`, campo `photo`, imagen ≤2MB). Devuelve el producto con `image_url` actualizado |
| GET | `/products/{id}/photo` | público | Sirve el archivo de la foto (la usan los `<img>` del frontend vía `image_url`) |
| POST | `/products/import` | **admin** | Importa productos desde el Excel que ya parseó el frontend: `{ rows: [{ row, name, barcode, sku, category, supplier, purchase_price, sale_price, tax_rate, stock, min_stock }] }`. Da de alta o actualiza (upsert por barcode/sku) fila por fila — una fila mala no tumba las demás. Responde `{ created, updated, errors: [{row, message}] }` |
| GET | `/suppliers` | cualquiera | Lista de proveedores |
| POST/PUT/DELETE | `/suppliers` | **admin** | Alta/edición/baja. Incluye `clave_sat` (catálogo SAT, para facturar). Bloqueado si tiene productos o compras asignadas |
| GET | `/purchases?supplier_id=` | **admin** | Historial de compras a proveedores |
| POST | `/purchases` | **admin** | Registra una compra: `{ supplier_id, purchase_date, items: [{product_id, quantity, unit_cost}] }` — sube el stock y actualiza el costo |
| GET | `/purchases/report?year=&month=` | **admin** | Reporte por proveedor, separado por tasa 16%/0% (mensual si mandas `month`, anual si no) |
| GET | `/customers?search=` | cualquiera | Busca clientes frecuentes (selector del POS) |
| POST | `/customers` | cualquiera | Registra un cliente: `{ name, phone }` — genera el número de cliente |
| GET | `/customers/{id}/balance` | cualquiera | Saldo de la promoción (acumulado, usado, disponible) |
| PUT/DELETE | `/customers/{id}` | **admin** | Edita o desactiva un cliente |
| POST | `/sales` | cualquiera | Cobra una venta: `{ items: [{product_id, quantity}], payment_method, amount_received, customer_id?, apply_loyalty_discount? }` |
| GET | `/sales` | cualquiera | Historial (paginado) |
| GET | `/sales/by-day?days=` | cualquiera | Totales de venta por día (gráficas de Inicio/Reportes) |
| GET | `/sales/by-payment-method?days=` | cualquiera | Desglose por método de pago (Reportes) |
| GET | `/sales/export?from=&to=` | cualquiera | Descarga CSV del historial de ventas (se abre en Excel) |
| GET | `/sales/by-seller?from=&to=` | **admin** | Total vendido por cada cajero (Top Vendedores) |
| GET | `/sales/{id}` | cualquiera | Detalle de una venta (para el ticket) |
| POST | `/sales/{id}/cancel` | **admin** | Cancela y regresa el stock. Requiere `{ reason }` |
| GET | `/cash-closings/summary?date=` | cualquiera | Ventas del día por método de pago + fondo inicial de ese día si ya se registró (vista previa antes de guardar el corte) |
| GET | `/cash-closings` | cualquiera | Historial de cortes de caja. Un cajero solo ve los suyos, el admin ve todos |
| POST | `/cash-closings` | cualquiera | Registra un corte: `{ date, expenses: [{description, amount}], final_count }` — el desglose de ventas y el fondo inicial los toma el servidor (de las ventas reales y del `CashOpening` de ese día) |
| GET | `/cash-openings/today` | cualquiera | El fondo con el que se abrió la caja hoy, o `null` si nadie lo ha registrado todavía |
| POST | `/cash-openings` | cualquiera | Registra el fondo inicial de HOY: `{ opening_amount }` — solo una vez al día, quien llega primero (no sobrescribe si ya existía) |
| PUT | `/cash-openings` | admin | Corrige el fondo inicial de un día: `{ date?, opening_amount }` (`date` por default hoy) — a diferencia de POST, SÍ sobrescribe |
| GET | `/held-sales` | cualquiera | Lista de ventas suspendidas |
| POST | `/held-sales` | cualquiera | Suspende el carrito actual: `{ reference_name, note?, items }` |
| DELETE | `/held-sales/{id}` | cualquiera | Descarta (o consume al recuperar) una venta suspendida |
| GET | `/users` | **admin** | Lista de trabajadores |
| POST/PUT/DELETE | `/users` | **admin** | Alta/edición/baja de trabajadores. `PUT` acepta password opcional |
| POST | `/notices` | cualquiera | Reporta un aviso: `{ type: "observacion"\|"producto_solicitado"\|"aviso_admin", message }`. `aviso_admin` solo lo puede crear un admin. El autor se toma del token |
| GET | `/notices?type=` | cualquiera | Lista de avisos, más reciente primero, con el nombre de quién lo creó. Un admin ve todo; un cajero solo ve los `aviso_admin` |
| DELETE | `/notices/{id}` | **admin** | Borra un aviso ya atendido |

### APP del cliente (fase 5)

Los usa `frontend-cliente/`. El token de un cliente **solo** abre las rutas
`/client/*`, y el de un trabajador no abre ninguna de ellas
(`EnsureAccountType`, alias `account:staff` / `account:customer`).

| Método | Ruta | Quién | Qué hace |
|---|---|---|---|
| GET | `/businesses?search=` | público | Catálogo de papelerías: id, nombre, color, logo, dirección, teléfono y horario (sin RFC) |
| GET | `/businesses/{id}` | público | Lo mismo de una papelería: con esto la APP se pinta con su marca (la liga `/n/{id}`) |
| POST | `/client/register` | público | `{ business_id, name, phone, email?, password }` → `{ token, customer }`. Si el teléfono ya es de un cliente del mostrador, no crea otra cuenta: pide que activen su acceso en «Clientes» |
| POST | `/client/login` | público | `{ business_id, login, password }` (`login` = teléfono, escrito como sea, o correo) → `{ token, customer }` |
| POST | `/client/logout` | cliente | Revoca su token |
| GET | `/client/me` | cliente | Su perfil y la marca de su papelería al día |
| GET | `/client/services`, `/client/staff` | cliente | Servicios activos y quién atiende (lo mismo que ve la Agenda) |
| GET | `/client/slots?service_id=&date=&user_id=` | cliente | Horarios libres `["09:00", "09:30", …]`: dentro del horario de atención, en el futuro, sin encimar citas de la misma persona, y con «Cualquiera» (sin `user_id`) solo si queda alguien libre |
| GET | `/client/appointments` | cliente | Sus citas de hoy en adelante, con servicio, quién atiende y estado |
| POST | `/client/appointments` | cliente | `{ service_id, user_id?, date, time, notes? }` → cita `pendiente` (sin `created_by`: así la Agenda la marca como «APP»). 422 si el horario ya no está libre |
| GET | `/client/membership` | cliente | `{ current, next, plans, loyalty, savings_total, visits_count, visits }` — su membresía, los planes, su saldo de cliente frecuente, lo ahorrado y sus visitas (compras y citas atendidas) |

### Notificaciones push (fase 6)

Estándar Web Push con llaves VAPID, sin Firebase ni paquetes extra
(`app/Support/WebPush.php`, solo usa openssl): en Android el aviso lo
entrega Firebase Cloud Messaging y en iPhone el servicio de Apple.

| Método | Ruta | Quién | Qué hace |
|---|---|---|---|
| POST | `/client/push-subscriptions` | cliente | `{ endpoint, keys: { p256dh, auth } }` — lo que da el navegador al activar los avisos. Solo acepta servicios de push reales (Google, Apple, Mozilla, Microsoft) |
| GET | `/client/promotions` | cliente | Promociones del último mes (se ven en Inicio aunque no tenga avisos) |
| POST | `/client/logout` | cliente | Acepta `{ endpoint }`: ese celular deja de recibir avisos de la cuenta |
| GET | `/promotions` | **admin** | `{ subscribers, promotions }`: a cuántos celulares llegaría y las últimas 10 |
| POST | `/promotions` | **admin** | `{ title, body }` — la guarda y la manda a todos los celulares de clientes con avisos; responde con `sent_count` |

Se avisa al cliente cuando el negocio confirma o cancela su cita
(`PUT /appointments/{id}`), un día antes de la cita (`citas:recordatorios`,
cada hora con `schedule:work`) y con cada promoción. `GET /client/me` trae
`push_key` (la llave pública) para activarlos.

Además, `POST`/`PUT /customers` aceptan `password` (opcional, mínimo 6):
con eso un cliente del mostrador entra a la APP con su teléfono. La lista
de `/customers` trae `has_app`.

### Suscripción de los negocios (fase 7)

`POST /register` ahora pide `subscription_code`: el ID que da el
administrador de Lapicera (da igual mayúsculas o minúsculas). Cada ID sirve
una sola vez; si no existe o ya se usó responde 422 «ID inválido…». El
negocio queda pagado por los meses del ID (`businesses.paid_until`; `null`
= sin vencimiento).

| Método | Ruta | Quién | Qué hace |
|---|---|---|---|
| GET | `/platform/overview` | **superadmin** | `{ monthly_price, income_this_month, businesses, codes }`: cada negocio con su dueño, `paid_until` y si está al corriente, y los últimos 50 IDs/cobros |
| POST | `/platform/codes` | **superadmin** | `{ months (1–12), note? }` → `{ code: "LAP-XXXX-XXXX", amount, … }` (201) |
| DELETE | `/platform/codes/{id}` | **superadmin** | Cancela un ID sin usar (422 si ya se usó) |
| POST | `/platform/businesses/{id}/renew` | **superadmin** | `{ months }` — suma meses (desde su vencimiento si sigue al corriente; si no, desde hoy) y registra el cobro |

Con la suscripción vencida, todo lo del negocio y de sus clientes responde
**402** con el mensaje para mostrar; `/me` y `/logout` (también los del
cliente) siguen respondiendo, y el catálogo `/businesses` ya no la muestra.
El superadmin es un usuario sin negocio (`business_id` null, rol
`superadmin`): solo ve su panel.

### Avisos al personal (fase 8)

Mismo Web Push de la fase 6, ahora también en la APP del negocio. Cada
celular registrado es de un cliente (`customer_id`) o de un trabajador
(`user_id`) en `push_subscriptions`; las promociones solo van a los de
clientes. `GET /me` y el login traen `push_key`.

| Método | Ruta | Quién | Qué hace |
|---|---|---|---|
| POST | `/push-subscriptions` | admin y cajero | `{ endpoint, keys: { p256dh, auth } }` — activa en ese celular los avisos de esa cuenta |
| POST | `/logout` | admin y cajero | Acepta `{ endpoint }`: ese celular deja de recibir los avisos de la cuenta |

| Aviso | A quién | Cuándo |
|---|---|---|
| Nueva cita | Dueños (rol admin) y el empleado que eligió el cliente | Al apartar desde la APP del cliente (`POST /client/appointments`) |
| Aviso de {trabajador} | Dueños | Cuando un cajero deja una observación o un producto solicitado |
| Producto(s) por agotarse | Dueños | En la venta que deja un producto en su mínimo o en cero (una vez por cada vez que pasa) |
| Cita a las HH:MM | El empleado asignado (si nadie la tiene, los dueños) | Una hora antes (`citas:avisos-personal`, cada 5 minutos) |
| Tu mensualidad de Lapicera | Dueños | 3 días o menos antes de `paid_until`, una vez por pago (`avisos:vencimientos`) |
| Saldo ganado | El cliente | Después de cada compra en la que ganó saldo de membresía |
| Membresía por vencer | El cliente | 3 días o menos antes de que termine, si no la ha renovado (`avisos:vencimientos`, cada hora de 9:00 a 20:00) |

Un aviso que no sale (sin internet, sin llaves VAPID) nunca frena la venta,
la cita o el aviso que lo provocó (`App\Support\StaffNotifier` usa
`WebPush::send`).

Pruébalos con Postman o Insomnia según se van necesitando, antes de
conectar el frontend.

## Cómo probar que "cancelar regresa el stock" realmente funciona

1. `POST /login` con `admin`/`admin123`, copia el `token`.
2. `GET /products?search=Lápiz` para ver el stock de "Lápiz HB #2".
3. `POST /sales` con `{"items":[{"product_id":1,"quantity":1}],"payment_method":"efectivo","amount_received":10}`.
4. Verifica que el stock bajó 1 en `GET /products/1`.
5. `POST /sales/{id}/cancel` con `{"reason":"prueba"}`.
6. Verifica que el stock volvió a su valor original.

## Notas de diseño (lo que no es obvio a simple vista)

- **El saldo de cliente frecuente nunca guarda un contador aparte**:
  cada venta guarda lo que ganó al cobrarse (`sales.loyalty_earned`: con
  membresía vigente, la mitad de su descuento — plan del 10% → 5% de la
  compra; sin membresía, nada) y lo que se usó de saldo (`discount_total`).
  El disponible es la suma de lo ganado menos lo usado en ventas no
  canceladas (`Customer::loyaltyBalance()`), así que cancelar una venta
  "regresa" las dos cosas sin código extra.
- **Comprar a un proveedor sí mueve inventario** (a diferencia de una venta
  suspendida): sube el stock, actualiza `purchase_price` al costo pagado, y
  queda en `stock_movements` como tipo `entrada`.
- **Una venta suspendida no aparta stock**: es solo un carrito guardado
  (JSON) hasta que de verdad se cobra. Si dos cajeros suspenden el mismo
  producto y luego lo venden por separado, gana el que cobre primero — para
  una papelería chica es un riesgo aceptable; si eso cambia, ahí es donde
  se agregaría expiración/reserva.
- **La foto de producto sube en un endpoint aparte** del `PUT /products/{id}`
  normal, porque PHP no procesa archivos en un PUT con `multipart/form-data`
  (es una limitación del protocolo, no de Laravel). Se guarda en
  `storage/app/public/products` vía el disco `public`.
- **La foto se sirve con una ruta de Laravel** (`GET /products/{id}/photo`,
  `ProductController::showPhoto()`), no con el symlink de
  `php artisan storage:link`: ese comando crea un enlace simbólico, y en
  Windows falla en silencio sin permisos de administrador (era la causa de
  "la foto sube pero no se ve"). Sirviendo el archivo directo desde Laravel
  no depende de symlinks — funciona igual en cualquier sistema operativo.
  Es una ruta pública (fuera de `auth:sanctum`) a propósito: un `<img>` no
  manda el header `Authorization`, y la foto no es información sensible.
  Al reemplazar una foto se borra la anterior del disco.
- **Avisos es una sola tabla con un campo `type`**, no tablas separadas
  para "observaciones", "artículos solicitados" y "avisos del admin": son
  la misma forma de dato (texto libre + quién lo escribió + cuándo), solo
  cambia la etiqueta y quién puede crear/ver cada una. El autor
  (`created_by`) se toma siempre de `$request->user()`, nunca del body —
  un cajero no puede reportar un aviso a nombre de otro, ni hacerse pasar
  por admin para crear un `aviso_admin` (`NoticeController::store()` lo
  bloquea con un 422 aunque alguien manipule el request a mano).
- **Un cajero solo ve los avisos tipo `aviso_admin`** (los que deja el
  administrador para todos, ej. "limpiar el mostrador"), nunca las
  observaciones o productos solicitados que reportaron otros cajeros —
  `NoticeController::index()` filtra por `$request->user()->isAdmin()`,
  no hay una ruta separada para cada rol.
- **El `enum` de `notices.type` se amplió con una migración `->change()`**
  (agregó `aviso_admin` a los dos valores originales). SQLite no soporta
  `ALTER COLUMN` de forma nativa, así que Laravel reconstruye la tabla por
  debajo (crea una tabla nueva con el `CHECK` actualizado, copia los
  datos, borra la vieja, renombra) — no hace falta el paquete
  `doctrine/dbal` desde Laravel 11, ya viene integrado.
- **Top Vendedores es admin-only**, a diferencia de la mayoría de los
  endpoints de ventas (que cualquiera lee): es desempeño individual de cada
  cajero, mismo criterio que ya se usaba para Compras a proveedores ("es
  contabilidad interna").
- **La exportación de ventas es un CSV, no un `.xlsx` real**: Excel lo abre
  exactamente igual con doble clic, y así no hace falta agregar una
  librería nueva (PhpSpreadsheet u otra) solo para generar un archivo que
  un `fputcsv` ya resuelve. Lleva un BOM UTF-8 al principio
  (`SaleController::export()`) para que los acentos/ñ no salgan mal en
  Excel — sin eso, "López" se ve como "LÃ³pez".
- **El cierre de caja recalcula el desglose por método de pago siempre en
  el servidor**, nunca confía en lo que mande el frontend — mismo criterio
  que el resto del sistema (el descuento de cliente frecuente, los totales
  de una venta). Una vez guardado, ese desglose queda fijo en la fila (no
  se vuelve a calcular después): un corte de caja es un documento
  histórico, como un ticket, no algo que cambie si después se cancela una
  venta de ese día.
- **El fondo inicial se pide una sola vez al día, no en cada cierre de
  caja**: `cash_openings` tiene su propia fila por día (columna `date`
  `unique`), la registra quien sea el primero en entrar ese día —cajero o
  admin, `CashOpeningController::today()`/`store()`— y `CashClosingController::store()`
  la toma de ahí en vez de pedirla en el formulario de cierre. Si un día no
  tiene fondo inicial registrado, no se puede cerrar la caja de ese día
  (422 con un mensaje claro), en vez de asumir 0 en silencio.
- **`PUT /cash-openings` (admin) corrige el fondo inicial, `POST` nunca
  sobrescribe**: se agregó porque el modal automático del fondo inicial
  (Shell, ver README del frontend) ha sido difícil de verificar sin poder
  correr el backend real en el entorno donde se desarrolló esto — así que,
  en vez de seguir mandando parches a ciegas sobre una lógica que en
  papel se ve correcta, se agregó una vía manual directa: si algún día el
  modal no aparece (por lo que sea — un valor de prueba que se quedó
  registrado, alguien que le dio guardar sin querer, etc.), un admin
  puede ver y corregir el fondo inicial de cualquier día directamente
  desde Cierre de Caja ("Editar" junto al fondo inicial), sin depender de
  que el modal funcione. `POST` (el que usa el modal) sigue sin
  sobrescribir nunca — es lo que lo hace seguro ante dos personas
  registrándolo casi al mismo tiempo — la corrección deliberada es un
  camino aparte y admin-only.
- **Cerrar la caja descarga el CSV del día automáticamente**: al guardar
  un corte, el frontend dispara `GET /sales/export?from=<fecha>&to=<fecha>`
  (el mismo endpoint que ya usaba Ventas) con el nombre
  `corte-caja-<fecha>.csv` — no fue necesario ningún endpoint nuevo ni
  lógica de exportación aparte, el corte de caja solo reutiliza el CSV de
  ventas ya filtrado a un solo día.
- **Los gastos/retiros del cierre de caja van en una columna `json`**, no
  en una tabla aparte: nunca se consultan ni se reportan por separado,
  solo se muestran junto con el corte al que pertenecen — una tabla
  `cash_closing_expenses` con su relación sería una capa extra sin ningún
  beneficio real aquí.
- **Solo la caja afecta el "efectivo esperado"**: tarjeta y transferencia
  no mueven el dinero físico del cajón, así que el cálculo es
  `fondo_inicial + ventas_efectivo - gastos`. La diferencia
  (`final_count - expected_cash`) es lo que detecta un faltante o un
  sobrante real en el conteo físico.
- **Un cajero solo ve sus propios cortes de caja**, el admin ve todos —
  mismo patrón de filtrado por rol que Avisos
  (`CashClosingController::index()`).
- **La zona horaria de la aplicación está fija a `America/Mexico_City`**
  (`config/app.php`, o `APP_TIMEZONE` en el `.env`), no al `UTC` que trae
  Laravel por default. Con `UTC`, pasadas las ~6pm en México el servidor ya
  "creía" que era el día siguiente para todo lo que usa `now()` o
  `created_at`: el ticket, la exportación a Excel, y sobre todo cualquier
  reporte filtrado por fecha (Top Vendedores, el resumen de Cierre de
  Caja) — una venta hecha en la noche quedaba guardada con fecha de
  "mañana" y por lo tanto no aparecía en los reportes de "hoy" hasta que
  el calendario alcanzaba esa fecha. Es un solo punto de configuración
  porque todo el sistema ya usaba `now()`/`whereDate()` de forma
  consistente — no hubo que tocar cada controlador por separado.
- **Reportes/Top Vendedores lentos no es un problema de "base de datos
  grande", es de índices faltantes**: a diferencia de MySQL, SQLite no
  indexa automáticamente las columnas de una llave foránea
  (`foreignId()->constrained()` solo agrega la restricción). Varias de las
  columnas que usan los JOIN de reportes (`sale_items.sale_id`,
  `sale_items.product_id`, `sales.user_id`, `purchases.supplier_id`,
  `purchase_items.purchase_id`/`product_id`) nunca tuvieron un índice
  explícito, así que cada consulta de Top Vendedores/Productos más
  vendidos/Compras por proveedor recorría la tabla completa en vez de ir
  directo a las filas que importan — y eso se nota cada vez más según
  crece el historial de ventas. Se corrige con una migración nueva
  (`2026_08_15_000017_add_report_query_indexes.php`), no cambiando de
  motor de base de datos: SQLite aguanta perfectamente el volumen de una
  papelería (miles o incluso decenas de miles de ventas) una vez que las
  consultas correctas tienen índice. Si más adelante el negocio crece
  mucho (varias sucursales escribiendo a la vez, por ejemplo) ahí sí
  tendría sentido evaluar MySQL/PostgreSQL, pero por volumen de datos no
  hace falta todavía.
- **Si sigue sintiéndose lento incluso con los índices**, el siguiente
  sospechoso no es la base de datos sino `php artisan serve` en sí: es un
  servidor pensado para desarrollo, y por default puede atender una sola
  petición a la vez — como Reportes pide varias tarjetas al mismo tiempo,
  se van formando en fila una detrás de otra en vez de resolverse en
  paralelo, aunque cada una individual ya sea rápida. Antes de instalar
  cualquier cosa, vale la pena probar arrancándolo con más de un
  "trabajador":
  ```
  PHP_CLI_SERVER_WORKERS=4 php artisan serve
  ```
  Si con eso se siente notoriamente mejor, confirma que este era el
  cuello de botella; si la tienda ya está en operación día a día (no solo
  probándolo), lo correcto a mediano plazo es servir el backend con algo
  pensado para eso (nginx + PHP-FPM, o similar) en vez del servidor de
  desarrollo — pero eso ya es una decisión de cómo se hospeda, no del
  código en sí.

## Siguiente paso

Con este backend corriendo, lo que sigue es el frontend Angular
consumiendo esta misma API — ver `../frontend/README.md`.
