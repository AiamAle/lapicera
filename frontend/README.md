# POS Lapicera — Frontend

Angular 21 (standalone components, signals). Cubre el sistema completo:
login con roles, Inicio (con gráficas y contenido según rol), Punto de
Venta con ticket con logo (con opción de reimprimir copia), ventas suspendidas, avisos de
trabajadores (con notificación tipo toast en cualquier pantalla),
Inventario, ventana dedicada de Consumibles/Calcetería con más vendidos,
Alertas, historial de Ventas con cancelación y exportación a Excel/CSV,
Cierre de Caja, CRUD de Productos, Clientes con promoción de frecuente,
Proveedores y compras, Reportes con gráficas, Top Vendedores, y gestión de
Trabajadores.

## Puesta en marcha

Con el backend ya corriendo en `http://localhost:8000` (ver
`../backend/README.md`):

```bash
npm install
npm start
# Abre http://localhost:4200
```

Si tu backend corre en otra URL/puerto, cámbialo en
`src/app/core/config.ts` (`API_URL`).

Si ya tenías el frontend corriendo de antes: no hay pasos especiales, solo
`npm start` (o si ya estaba corriendo, Angular recarga solo con los
archivos nuevos).

## Usuarios de prueba y qué ve cada uno

| Usuario | Contraseña | Ve en el sidebar |
|---|---|---|
| `admin` | `admin123` | Todo: Inicio, Punto de Venta, Suspendidas, Avisos, Inventario, Consumibles, Alertas, Ventas, Cierre de Caja, Productos, Clientes, Proveedores, Reportes, Trabajadores |
| `cajero1` | `cajero123` | Inicio, Punto de Venta, Suspendidas, Avisos, Inventario, Ventas, Cierre de Caja |
| (la que crees con `php artisan plataforma:admin`) | (la tuya) | Sin sidebar: solo el panel del administrador de Lapicera (`/plataforma`), para generar IDs de suscripción y renovar negocios |

Fase 7: si la suscripción del negocio venció, cualquier pantalla lleva a
`/suscripcion` con el mensaje del servidor («Contáctate con el administrador
de Lapicera para renovarla»); el interceptor lo hace con el 402. La app del
celular (`frontend-ionic/`) hace lo mismo.

Si un cajero intenta entrar directo a una URL admin (ej. `/productos`), el
`roleGuard` lo regresa a `/pos` — no es que falte la pantalla, es la
restricción de rol funcionando. **Suspendidas, Avisos, Inventario y Cierre
de Caja son las únicas pantallas nuevas que ve el cajero**: recuperar una
venta en espera, reportar (o leer) un aviso, consultar existencias/más
vendidos, y cerrar su caja al final del turno, son parte de trabajar en el
mostrador, no tareas administrativas — Inventario es de solo lectura
(buscar/filtrar y ver el ranking de más vendidos), reabastecer sigue siendo
desde Alertas, que solo ve el admin. **El ranking de Top Vendedores vive
dentro de Reportes** (no es una pantalla aparte) y por lo tanto también es
solo para admin: es desempeño individual de cada cajero, no algo que un
cajero deba ver de sus compañeros. En Avisos, cada rol solo ve la opción de
formulario que le toca: el cajero reporta una observación o un producto
solicitado; el admin solo puede dejar un aviso para todos (ej. "limpiar el
mostrador") — no tiene sentido que el admin se reporte cosas a sí mismo.
El cajero ve los avisos que dejó el admin, pero no ve lo que reportaron
otros cajeros, ni puede borrar avisos. El admin ve y borra todo.

El Inicio también cambia de contenido según el rol, no solo el sidebar: el
cajero ve nada más "Ventas de hoy" y "Número de ventas hoy" (lo que necesita
para su turno); el admin ve además el catálogo, alertas de stock, accesos
rápidos y las gráficas (ventas de los últimos 7 días y estado del
inventario).

## Cómo está organizado

```
src/app/
  core/              → auth.ts (sesión/token), interceptor, guards (auth y rol), config.ts
  models/            → interfaces TypeScript (Product, Sale, Customer, Purchase, HeldSale, ...)
  services/          → un servicio HTTP por entidad (incluye reports.ts, held-sales.ts, customers.ts, purchases.ts)
  layout/shell/      → sidebar (según rol) + router-outlet
  pages/login/       → login
  pages/inicio/      → dashboard con KPIs y gráficas (contenido según rol)
  pages/pos/         → Punto de Venta: búsqueda/escaneo, carrito, cliente/promoción, suspender, cobro
  pages/suspendidas/ → lista de ventas en espera, recuperar o descartar
  pages/avisos/      → reportar/leer avisos, filtrados por rol (ver notas de diseño)
  pages/inventario/  → tabla de productos con estado/filtro por departamento + más vendidos de toda la tienda
  pages/consumibles/ → ventana dedicada a dulces/refrescos/galletas/calcetas + más vendidos
  pages/alertas/     → stock bajo/agotado + reabastecer sin salir de la pantalla
  pages/ventas/      → historial (con columna de cliente), ver ticket, cancelar (admin), exportar a Excel/CSV
  pages/cierre-caja/ → corte de caja: fondo inicial (+corrección admin), ventas por método de pago, gastos, conteo físico, descarga CSV del día al cerrar
  pages/productos/   → alta/edición de productos, incluye tasa de IVA (admin)
  pages/clientes/    → alta/edición de clientes frecuentes + saldo de promoción (admin)
  pages/proveedores/ → CRUD de proveedores, registrar compras, reporte mensual/anual (admin)
  pages/reportes/    → gráficas: ventas, métodos de pago, más vendidos, compras por proveedor, top vendedores (admin)
  pages/trabajadores/→ alta/edición de usuarios del sistema (admin)
  shared/ticket/     → ticket imprimible (con botón de reimprimir copia) reutilizado por POS y Ventas
```

## Notas de diseño

- **Autenticación por token**, no por cookies: el interceptor
  (`core/auth-interceptor.ts`) agrega `Authorization: Bearer {token}` a
  cada request y cierra sesión automáticamente si el backend responde 401.
- **Escaneo de código de barras**: el campo de búsqueda del Punto de Venta
  no necesita ninguna librería — un lector USB estándar "teclea" el
  código y manda Enter, que el componente intercepta para buscar
  coincidencia exacta y agregar al carrito al instante.
- **El Punto de Venta ya no muestra ni calcula IVA**: a petición de Ale, el
  IVA no se desglosa al cliente en el mostrador. `product.tax_rate` se
  sigue configurando en Productos, pero ahora solo lo usa el módulo de
  Proveedores/Compras (ver `../backend/README.md`, sección "Por qué el IVA
  ya no aparece en el Punto de Venta"). El total de una venta es
  `subtotal - descuento por promoción`, nada más.
- **Un ticket por impresión, no dos**: antes se imprimían automáticamente
  "Copia Cliente" + "Copia Negocio" pegadas en el mismo trabajo de
  impresión (para no depender de la opción "2 copias" del diálogo del
  sistema operativo, que muchas impresoras térmicas ESC/POS ignoran) —
  pero eso significaba que CADA venta salía doble aunque solo hiciera
  falta un ticket, y el rollo se sentía "cortado" al saltar de una copia
  a la siguiente sin que se notara la división. Ahora `shared/ticket/`
  imprime un solo ticket; el botón dice "Imprimir" y, después de la
  primera vez (`hasPrinted`, que se activa con el evento `afterprint` —
  se cierra el diálogo, se haya impreso o cancelado), el mismo botón pasa
  a decir "Imprimir copia": cada click siguiente reimprime el mismo
  ticket, ahora marcado "— Copia —" tanto en pantalla como en papel, para
  quien de verdad necesite un duplicado (ej. se atascó el papel, o piden
  una copia para el negocio aparte de la del cliente).
- **`.no-print` es una clase global (`src/styles.scss`), no del
  componente Ticket**: el bug real detrás de "sale feo, se cuela un
  botón" era que `pos.html` y `ventas.html` ya marcaban sus propios
  botones/avisos con `class="no-print"` (el botón "+ Nueva venta", "←
  Volver al historial", etc.), pero la regla `.no-print { display: none
  }` solo existía dentro de `ticket.scss` — y las hojas de estilo de un
  componente en Angular están encapsuladas por defecto, así que esa regla
  NUNCA alcanzaba a `pos.html` ni a `ventas.html`, aunque los tres usaran
  el mismo nombre de clase. El botón de "Nueva venta" se colaba
  literalmente dentro del ticket impreso. Se corrigió moviendo la regla
  una sola vez al global (`styles.scss`, sin encapsular, alcanza
  cualquier componente) — cualquier pantalla nueva que agregue algo con
  `class="no-print"` junto a un ticket ya queda cubierta automáticamente,
  sin tener que repetir la regla component por componente.
- **Al imprimir sale solo el ticket, nunca el menú lateral**: cada pantalla
  que muestra el ticket (POS al cobrar, Ventas al ver el detalle) ya
  marcaba con `no-print` sus propios botones/avisos, pero el menú lateral
  (`.sidebar`) no es parte de esas pantallas — es del Shell que las
  envuelve a todas, así que ninguna página podía ocultarlo por su cuenta.
  Faltaba resetearlo una sola vez ahí arriba: `layout/shell/shell.scss`
  oculta `.sidebar` (y el stack de notificaciones) en `@media print` y
  regresa el padding del contenido a 0, para que el ticket de 58mm no
  quede corrido ni recortado por el espacio que antes ocupaba el menú.
- **Ticket ajustado a ~48mm imprimibles, no a los 58mm del rollo**: en una
  impresora térmica de 58mm el ROLLO mide 58mm, pero el cabezal solo
  alcanza a imprimir sobre unos 48mm de eso — el resto es margen mecánico
  que el papel tiene pero el cabezal nunca toca. El primer intento de
  arreglar esto asumió que el problema era que el driver no respetaba
  `@page { size: 58mm }` (centrando un ticket angosto dentro de una
  página más ancha de lo esperado) y lo cambió a `width: 100%` — ayudó
  con el descuadre, pero una prueba real en papel (foto del ticket físico,
  no una vista previa) mostró que el texto TODAVÍA se cortaba, y de forma
  reveladora: el texto pegado a la izquierda sobrevivía casi completo
  ("Subtotal" completo) pero lo que cuelga del lado derecho de cada línea
  (el precio, alineado con `justify-content: space-between`) se cortaba
  primero y peor (el "$50.00" de Subtotal desaparecía casi entero). Esa
  fue la pista real: no era un problema de centrado, era que el 100% del
  ancho de página seguía siendo más ancho que lo que el cabezal alcanza a
  imprimir. Ahora `.ticket` pide `width: 48mm` fijo (no 100%, no 58mm) y
  `margin: 0` para quedar pegado al borde por donde arranca a imprimir de
  verdad. Si en la impresora de la tienda todavía se corta un poco, el
  siguiente ajuste es achicar solo ese número (47mm, 46mm...) hasta que
  quepa por completo — está comentado en `ticket.scss` exactamente dónde.
  `:host { display: block; width: 100%; }` se quedó igual (necesario para
  que `<app-ticket>`, que vive dentro de un flex-container que lo centra
  en POS y en Ventas, no dependa de tocar el CSS de esas dos pantallas —
  mismo motivo que `.no-print`: cada componente está encapsulado). Si
  algún día cambia a una impresora de 80mm, son los dos valores que hay
  que tocar en `ticket.scss` (el `@page size` y el `width` de `.ticket`,
  ambos comentados ahí mismo).
- **Logo en el ticket**: `frontend/public/logo.jpg` (se sirve en `/logo.jpg`
  por convención de Angular — cualquier archivo en `public/` se copia tal
  cual al build). Para cambiarlo, solo hay que reemplazar ese archivo.
- **Promoción de cliente frecuente**: el Punto de Venta busca el cliente
  por nombre/número, muestra su saldo disponible (`GET
  /customers/{id}/balance`) y dos casillas — aplicar el descuento o no —
  antes de cobrar. El descuento final siempre lo recalcula el servidor;
  lo que se ve en el carrito es solo una vista previa.
  # ponytail: el cálculo real vive en el backend (Customer::loyaltyBalance()),
  el frontend nunca decide el monto, solo lo muestra.
- **Ventas suspendidas no apartan stock**: al recuperar una venta desde
  `pages/suspendidas`, el frontend borra el registro en el servidor
  *antes* de navegar al POS (evita que dos cajeros la recuperen a la vez)
  y vuelve a pedir cada producto por su ID para refrescar precio/stock
  actuales — nunca confía en los precios guardados en el momento de
  suspenderla, porque pudieron cambiar.
- **Consumibles reutiliza los mismos endpoints que Inventario** (`GET
  /products?department=`), solo que combina `consumibles` +
  `calceteria` en una sola vista y le agrega el ranking de más vendidos —
  no hay lógica de negocio nueva, es una vista distinta de los mismos
  datos.
- **El "Más vendidos" de Inventario es el mismo componente visual que el
  de Consumibles** (misma `.best-sellers-card`/`.best-sellers-list`), pero
  la llamada es distinta: Inventario pide `bestSellers()` sin
  `department` (ranking de toda la tienda), mientras que Consumibles pide
  dos rankings por separado (`consumibles` y `calceteria`) y los combina —
  porque Consumibles necesita mezclar justo esos dos departamentos e
  Inventario no necesita filtrar nada.
- **Todas las gráficas (Inicio y Reportes) son SVG/CSS hechos a mano**, sin
  librería externa — con el número de gráficas que se necesitan no vale la
  pena el peso extra de una librería de charts para una app que se busca
  ligera.
- **Foto de producto**: opcional, se sube desde Productos (campo de
  archivo + vista previa antes de guardar). Es una llamada aparte al
  backend (`POST /products/{id}/photo`, no el `PUT` normal) que se dispara
  justo después de crear/editar el producto — ver el porqué en
  `../backend/README.md`. La miniatura se ve junto a cada producto en las
  cinco pantallas donde tiene sentido identificarlo a simple vista:
  Productos, Alertas, Inventario, Consumibles/Calcetería y el buscador del
  Punto de Venta. El backend manda `image_url` como ruta relativa (en
  `Product` y también en la forma reducida `ProductAlert` de
  `/products/alerts`); `productPhotoUrl()` en `models/product.ts` es la
  única función que arma la URL completa — la usan los cinco componentes
  (`protected readonly photoUrl = productPhotoUrl;`) para no repetir esa
  lógica.
- **Reabastecer desde Alertas** manda solo `{ stock: nuevoValor }` (no
  todo el formulario del producto) — el backend acepta updates parciales
  en `PUT /products/{id}`.
- **Cancelar una venta** exige un motivo y, en el backend, el rol admin;
  al confirmar, el inventario se restaura automáticamente (y con eso
  también se revierte cualquier promoción acumulada o redimida de esa
  venta, sin código extra — ver notas de diseño del backend) y la tabla
  de Ventas se refresca sola.
- **Avisos**: el formulario de creación es distinto por rol, no un
  selector de tres opciones para todos — el cajero elige entre
  "Observación" y "Producto solicitado"; el admin no elige nada, su
  `type` se fija a `aviso_admin` en `ngOnInit()` y el formulario solo
  muestra el textarea (no tendría sentido que el admin se reporte algo a
  sí mismo). El backend también usa una sola tabla con un campo `type`.
  `GET /notices` ya no es admin-only: lo llaman ambos roles, y es el
  backend quien decide qué ve cada quién (un cajero solo recibe los
  `aviso_admin`) — el frontend no filtra nada por su cuenta, solo oculta
  el selector de filtro y el botón de borrar si no es admin (el admin sí
  sigue viendo y filtrando los tres tipos en el listado, solo cambió lo
  que puede *crear*). Esto evita que un cajero pueda ver avisos ajenos con
  solo inspeccionar
  el request en las herramientas del navegador.
- **Notificaciones de avisos en cualquier pantalla**: `layout/shell/shell.ts`
  (el componente que envuelve todas las páginas, siempre montado mientras
  hay sesión) hace polling de `GET /notices` cada 20 segundos y muestra un
  toast flotante cuando aparece un aviso nuevo — así llega aunque el
  trabajador esté en Inventario, el Punto de Venta o cualquier otra
  pantalla, no solo en Avisos. No hace falta WebSockets/SSE para esto: es
  una tienda chica con pocos usuarios conectados a la vez, y el mismo
  filtro por rol del backend ya aplica (un cajero jamás recibe un toast de
  un aviso que no le corresponde, porque `GET /notices` ni se lo manda). La
  primera consulta al entrar solo establece la línea base (no notifica
  avisos que ya existían); de ahí en más, todo lo nuevo se muestra, excepto
  lo que uno mismo acaba de crear. El toast es clicable y lleva a
  `/avisos`. `noticeTypeLabel()` se movió a `models/notice.ts` para que
  tanto Avisos como el Shell usen la misma traducción de tipo, en vez de
  repetirla. Fase 8: el mismo polling revisa `GET /appointments` (de hoy a
  dos semanas) y avisa de las citas que apartan los clientes desde su APP
  (`created_by` null): al admin todas, al cajero las que eligieron con él;
  ese toast lleva a `/agenda`.
- **Top Vendedores vive dentro de Reportes**, como una tarjeta más (no una
  pantalla aparte): reutiliza tal cual la misma lista rankeada que ya usan
  "Productos más vendidos" y "Compras a proveedores" en esa misma pantalla
  (`.rank-list`), solo con medallas 🥇🥈🥉 antepuestas al nombre en los tres
  primeros lugares — nació como página independiente y se replegó aquí
  porque es exactamente el mismo tipo de contenido que las otras tarjetas
  de Reportes. Es la única tarjeta con selector de periodo (Hoy/7 días/30
  días/Todo); las demás se quedaron con su ventana fija (30 días, año en
  curso, etc.) porque nadie pidió filtrarlas y añadir un control a cada una
  sin necesidad sería una pantalla más complicada, no más útil. Por
  defecto arranca en "30 días" — mientras se buscaba el bug de "no
  muestra nada" arrancaba en "Todo" a propósito, para que el ranking no
  dependiera de que el cálculo de fechas le acertara; ya con el bug real
  encontrado y corregido (era `toISOString()`, ver abajo) no hacía falta
  seguir pagando el costo de agregar TODO el historial de ventas en cada
  visita a Reportes, así que se regresó a 30 días como las demás
  tarjetas. El cálculo de rango de fechas lo comparte con el exportador
  de Ventas vía `core/date-range.ts`, para no calcular "hace 7 días" en
  dos lugares distintos — ese archivo arma la fecha con
  `getFullYear/getMonth/getDate` (hora local del navegador) y nunca con
  `toISOString()`, que siempre convierte a UTC: en México (UTC-6), entre
  las 6pm y la medianoche `toISOString()` ya reporta el día siguiente, y
  esa fecha adelantada se colaba tal cual al nombre del CSV exportado
  (`ventas_2026-08-22...` siendo aún 21) y al rango que se le pedía al
  backend. Si "Top Vendedores" se ve vacío de nuevo, la tarjeta ahora
  distingue en pantalla "sin ventas en este periodo" (gris) de "no se
  pudo cargar" (rojo) — antes ambos casos se veían exactamente igual de
  vacíos, sin pista de cuál era; un rojo persistente ahí apunta a un
  problema del backend (revisar que las migraciones estén corridas), no a
  que de verdad no haya ventas.
- **Las 5 tarjetas de Reportes cargan en paralelo y cada una se pinta sola
  en cuanto le llega su respuesta** — antes un solo `loading` ocultaba
  TODA la pantalla (sin ningún texto ni spinner, literalmente en blanco)
  hasta que la más lenta de las 5 peticiones terminaba, así que aunque 4
  de las 5 ya tuvieran datos listos, se sentía como que "no carga nada".
  Quitar esa barrera única no reduce el trabajo que hace el servidor, pero
  sí hace que la pantalla se sienta viva de inmediato en vez de congelada.
- **Exportar a Excel es en realidad un CSV**: Excel lo abre directo con
  doble clic, así que no hace falta generar un `.xlsx` real ni agregar
  ninguna librería nueva. Los botones Hoy/Esta semana/Este mes en Ventas
  descargan el archivo pidiéndolo como `blob` y disparando un `<a download>`
  temporal — no es un link normal porque la respuesta no es JSON. El
  nombre del archivo también sale de `core/date-range.ts`, así que ya
  hereda la misma corrección de fecha que Top Vendedores.
- **Cierre de Caja muestra una vista previa en pantalla** (efectivo
  esperado, diferencia) que se recalcula al vuelo mientras el cajero llena
  el formulario, pero es solo eso — una vista previa. El servidor vuelve a
  calcular todo desde las ventas reales al guardar, igual que el descuento
  de cliente frecuente en el Punto de Venta. Los gastos/retiros se agregan
  como una lista dinámica (descripción + monto) antes de guardar. Un
  cajero solo ve los cortes que él mismo registró en el historial de abajo
  del formulario; el admin ve todos — mismo filtrado por rol que Avisos.
- **El fondo inicial ya no se escribe en Cierre de Caja**: se ve como un
  dato más de la tarjeta de resumen (junto a efectivo/tarjeta/transferencia),
  tomado de `GET /cash-closings/summary`. Si el día que se está cerrando no
  tiene fondo inicial registrado, se muestra en rojo y el botón "Cerrar
  caja" se deshabilita — no deja adivinar un monto.
- **El fondo inicial se pide una sola vez al día, al entrar**: apenas el
  Shell carga (`ngOnInit`), pregunta `GET /cash-openings/today` — si nadie
  lo ha registrado ese día, aparece un modal ("¿Con cuánto se abrió la caja
  hoy?") sobre cualquier pantalla, se lo pida a un cajero o al admin, quien
  haya entrado primero. En cuanto alguien lo guarda, esa fila ya existe
  para todo el día y nadie más lo vuelve a ver — el modal solo desaparece
  sin guardar nada si tocas "Ahora no" (vuelve a preguntar la próxima vez
  que se entre, porque de verdad no se guardó). Es una sola pregunta al día
  para toda la tienda, no por cajero ni por sesión. Si la consulta
  `GET /cash-openings/today` falla (backend caído, migraciones sin correr,
  etc.), el modal ahora aparece igual en vez de quedarse en silencio — es
  la opción segura, porque si en realidad ya había un fondo registrado el
  backend lo detecta solo (`firstOrCreate` por fecha) y el monto que se
  reenvíe no se usa. Y si el guardado mismo falla, el modal ya muestra un
  mensaje en rojo en vez de simplemente dejar de "Guardando…" sin decir
  nada. **Si el modal nunca aparecía antes de este cambio**, lo más
  probable es que falten las migraciones de `cash_closings`/`cash_openings`
  — ver la sección de actualización en el README del backend.
- **Cierre de Caja ahora deja corregir el fondo inicial a mano ("Editar",
  admin-only, junto al valor en la tarjeta de resumen)**: es la salida de
  emergencia para cuando el modal automático de arriba no coopera por el
  motivo que sea — un valor de prueba que se quedó registrado, un typo,
  o simplemente el modal sin aparecer y nadie sabe por qué todavía. Usa
  `PUT /cash-openings` (ver README del backend), que a diferencia del
  `POST` del modal SÍ sobrescribe lo que ya había — por eso es admin-only,
  y por eso el modal automático se quedó con `POST` (nunca sobrescribe,
  que es lo que lo hace seguro entre dos personas registrándolo casi al
  mismo tiempo). Sirve tanto para corregir como para registrar el fondo
  del día si por lo que sea nunca llegó a pedirse solo.
- **Cerrar la caja descarga el CSV del día de una vez**: al guardar el
  corte (`CierreCaja.save()`), justo después de que el servidor confirma,
  se dispara la misma descarga que ya usaba Ventas (`Sales.export()`) pero
  acotada a esa sola fecha, con el nombre `corte-caja-<fecha>.csv` en vez
  de `ventas_<fecha>.csv` — no hizo falta ningún endpoint nuevo, solo
  reutilizar el export de Ventas con `from = to = la fecha del corte`.

## Fuera de alcance (lo construye Ale aparte)

La tienda en línea / venta por internet se excluyó a propósito: Ale la va
a construir por su cuenta. Este frontend cubre todo lo que pidió *dentro*
del punto de venta.
