# Sistema POS — Papelería Lapicera
### Documento de requerimientos y esquema de datos — Fase 1 (POS esencial)

---

## 1. Alcance de esta fase

Con una lista de requerimientos tan grande, la Fase 1 se enfoca en lo que se usa **todos los días en el mostrador**. Todo lo demás (fidelización, proveedores completo, apartados, gráficas, tienda en línea) queda documentado para fases posteriores, pero el modelo de datos ya está pensado para no tener que rehacer trabajo cuando lleguemos ahí.

**Incluido en Fase 1:**

1. Usuarios y roles (administrador / cajero)
2. Inventario: categorías (incluye dulcería/consumibles/calcetería como filtro), proveedor básico por producto, código de barras
3. Alertas de stock bajo / agotado
4. Punto de venta: carrito, escaneo, cálculo de IVA, métodos de pago, folio consecutivo
5. Ticket: vista previa antes de imprimir + copia doble (cliente / negocio)
6. Historial de ventas
7. Cancelación de venta con reversión automática de inventario

**Fuera de esta fase (se retoma en Fase 2 / Fase 3):**

- Clientes frecuentes y fidelización (2% acumulado, redención semestral, descuento en ticket)
- Módulo completo de proveedores y compras (reportes mensual/anual por tasa de IVA 16%/0%)
- Reportes con gráficas (ventas por categoría, por método de pago, más vendidos, etc.)
- Ventas en espera / apartados
- Tienda en línea
- Facturación fiscal CFDI (ver nota en la sección 4)

---

## 2. Stack técnico confirmado

| Capa | Elección | Por qué |
|---|---|---|
| Backend | Laravel (PHP 8.4) | La mayoría de los requerimientos son lógica de negocio transaccional (acumulación de puntos, reversión de stock, reportes cruzados), no administración de contenido — ahí Laravel/Eloquent rinde mejor que un CMS headless como Strapi. |
| Base de datos | SQLite | Cero administración de servidor, ligera para una compu de recursos medios, perfecta para una sola caja/sucursal. Se usa a través de Eloquent, así que migrar a MySQL/Postgres el día que haga falta (varias cajas concurrentes, tienda en línea con tráfico real) es cambiar configuración, no reescribir código. |
| Autenticación | Laravel Sanctum | Tokens de API simples, hechos para que un frontend (Angular) consuma una API propia. Roles se manejan con una columna `role` en `users` (admin/cajero) — no hace falta un paquete de permisos granular todavía. |
| Frontend mostrador | Angular | Las pantallas de referencia son de escritorio/tablet (sidebar, tablas, dashboard). Un lector de código de barras USB "teclea" en cualquier input web, así que no se necesita Ionic para escanear en el mostrador. Instalable como PWA si se quiere ícono tipo app. |
| Frontend móvil | Ionic (diferido) | Se retoma solo si de verdad se necesita cámara para escanear desde celular, o subir la app a Google Play/App Store — por ejemplo, para que el dueño revise alertas/reportes desde su teléfono. |

### Programas a instalar para desarrollar

- **PHP 8.4** y **Composer** (ya verificados en este entorno) — para correr Laravel.
- **Node.js** y **npm** (ya verificados) — para Angular.
- **Angular CLI**: `npm install -g @angular/cli`
- **Git** — control de versiones desde el día uno.
- **Editor**: VS Code recomendado (extensiones de PHP/Laravel y Angular).
- **DB Browser for SQLite** (gratis, con interfaz gráfica) — para abrir e inspeccionar visualmente el archivo `database.sqlite` mientras se desarrolla.
- **Postman** o **Insomnia** — para probar los endpoints de la API a medida que se construyen, antes de conectarlos al frontend.
- Servidor local: `php artisan serve` es suficiente para desarrollo; no hace falta instalar Apache/Nginx/XAMPP en esta etapa.

---

## 3. Requerimientos funcionales — detalle Fase 1

### 3.1 Usuarios y roles
- Cada trabajador tiene su propio usuario (nombre + contraseña) y un rol: `admin` o `cajero`.
- El rol `cajero` solo ve/usa la pantalla de Punto de Venta (y puede consultar el historial para reimprimir un ticket). El rol `admin` ve todo: inventario, productos, alertas, ventas, reportes.
- Un usuario se puede desactivar (dar de baja) sin borrar su historial de ventas.

### 3.2 Inventario y productos
- CRUD de productos: nombre, código de barras, SKU, categoría, proveedor, precio de compra, precio de venta, existencias, stock mínimo.
- Las categorías incluyen un campo de "departamento" (papelería, consumibles, calcetería) para poder filtrar la vista de dulces/refrescos/galletas/calcetas sin construir un sistema aparte — mismo inventario, misma tabla, distinto filtro.
- Escaneo por código de barras: en el mostrador, un lector USB estándar funciona como teclado, así que el campo de búsqueda del Punto de Venta simplemente recibe el código y busca el producto — no requiere hardware ni librería especial en Fase 1.
- Alertas: se calculan comparando `stock` contra `min_stock` — no es una tabla aparte, es una consulta sobre `products`.

### 3.3 Punto de venta
- Carrito con productos, cantidades, subtotal, IVA (16%), total.
- Métodos de pago: efectivo (con cálculo de cambio), tarjeta, transferencia.
- Al cobrar, se genera un folio consecutivo (`VTA-2026-0848`) y se descuenta el stock de cada producto vendido.

### 3.4 Ticket e impresión
- Vista previa antes de imprimir: se resuelve renderizando el ticket como HTML a 80 mm de ancho con CSS de impresión — es, literalmente, el diálogo nativo de impresión del navegador.
- Copia doble (cliente / negocio): dos bloques del ticket en el mismo trabajo de impresión, o imprimir 2 copias desde el mismo diálogo.

### 3.5 Historial de ventas
- Lista de ventas con folio, fecha, hora, productos, total, método de pago.
- Ver el detalle/ticket de cualquier venta pasada.

### 3.6 Cancelación de venta
- Solo disponible para el rol `admin` (para evitar que un cajero cancele ventas y se quede con el efectivo).
- Al cancelar, se pide un motivo, se marca la venta como `cancelada`, y el stock de cada producto vuelve automáticamente a su cantidad anterior.
- Cada cambio de inventario (venta, cancelación) queda registrado en una bitácora (`stock_movements`) para poder auditar "por qué el stock está en X" en cualquier momento — esto también deja lista la base para los reportes de más vendidos en Fase 2.

---

## 4. Nota sobre facturación fiscal (CFDI)

Preguntaste si hace falta facturación fiscal real o solo control interno — aquí la diferencia:

- **Control interno** (lo que ya reflejan tus capturas): el ticket muestra el IVA desglosado (16%) para que tú sepas cuánto cobraste de impuesto, pero no es un comprobante fiscal válido ante el SAT. No requiere el RFC del cliente, no lleva UUID ni sello digital, y no necesita ningún proveedor externo. Es lo que usan la mayoría de las papelerías/tiendas pequeñas para el día a día.
- **CFDI (factura electrónica real)**: para emitir una factura que el SAT reconozca, se necesita el RFC y datos fiscales del cliente, un Certificado de Sello Digital (CSD) de tu negocio, y contratar un **PAC** (Proveedor Autorizado de Certificación — por ejemplo Facturama, SW Sapien) que timbra cada factura, normalmente con un costo por timbre o mensualidad. Es una integración aparte, no algo que se construya "de paso".

**Recomendación:** empezar con control interno (que es exactamente lo que ya diseñaste en el ticket de tus capturas) y dejar el CFDI como una integración independiente para cuando de verdad un cliente lo pida — el esquema de `sales` ya captura todo lo necesario (subtotal, IVA, total) para conectarlo a un PAC después sin rediseñar nada.

---

## 5. Esquema de base de datos — Fase 1

Siete tablas. Las relaciones están pensadas para que Fase 2 (clientes/fidelización, proveedores/compras) se agregue con tablas nuevas y una o dos columnas extra, sin tocar lo que ya funciona.

### `users`
| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| name | string | Nombre completo |
| username | string, unique | Para iniciar sesión (no todos los cajeros tienen email) |
| email | string, unique, nullable | Opcional |
| password | string | Hasheado |
| role | enum('admin','cajero') | |
| active | boolean, default true | Para dar de baja sin borrar historial |
| timestamps | | |

### `categories`
| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| name | string | Ej. "Escritura", "Cuadernos", "Dulces", "Calcetas escolares" |
| department | enum('papeleria','consumibles','calceteria') | Para filtrar la "ventana" de dulces/calcetas |
| timestamps | | |

### `suppliers` (versión mínima — se amplía en Fase 2)
| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| name | string | |
| contact_name | string, nullable | |
| phone | string, nullable | |
| email | string, nullable | |
| timestamps | | |

### `products`
| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| category_id | FK → categories | |
| supplier_id | FK → suppliers, nullable | |
| name | string | |
| barcode | string, unique, nullable | |
| sku | string, unique, nullable | |
| purchase_price | decimal(10,2) | |
| sale_price | decimal(10,2) | |
| stock | integer, default 0 | |
| min_stock | integer, default 0 | |
| image_path | string, nullable | |
| active | boolean, default true | |
| timestamps | | |

### `sales`
| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| folio | string, unique | VTA-2026-0848 |
| user_id | FK → users | Cajero que la realizó |
| subtotal | decimal(10,2) | |
| tax_total | decimal(10,2) | |
| discount_total | decimal(10,2), default 0 | Reservado para Fase 2 (fidelización) |
| total | decimal(10,2) | |
| payment_method | enum('efectivo','tarjeta','transferencia') | |
| amount_received | decimal(10,2), nullable | |
| change_given | decimal(10,2), nullable | |
| status | enum('completada','cancelada') | |
| cancelled_at | timestamp, nullable | |
| cancelled_by | FK → users, nullable | |
| cancel_reason | string, nullable | |
| timestamps | | |

### `sale_items`
| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| sale_id | FK → sales | |
| product_id | FK → products | |
| product_name | string | Copia del nombre al momento de vender (por si el producto cambia de nombre después) |
| quantity | integer | |
| unit_price | decimal(10,2) | |
| subtotal | decimal(10,2) | |
| timestamps | | |

### `stock_movements`
| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| product_id | FK → products | |
| type | enum('venta','cancelacion','ajuste','entrada') | |
| quantity_change | integer | Positivo o negativo |
| sale_id | FK → sales, nullable | |
| user_id | FK → users | Quién generó el movimiento |
| notes | string, nullable | |
| created_at | timestamp | Es una bitácora, no lleva `updated_at` |

### Relaciones (resumen)

```
users 1───* sales (cajero)
users 1───* sales (cancelado_por)
users 1───* stock_movements

categories 1───* products
suppliers  1───* products

products 1───* sale_items
products 1───* stock_movements

sales 1───* sale_items
sales 1───* stock_movements
```

---

## 6. Próximos pasos

1. Revisar este esquema — es más fácil ajustar nombres de columnas ahora que después de tener la API y el frontend construidos encima.
2. Con el esquema confirmado, se entrega el proyecto Laravel ya con estas migraciones corriendo contra SQLite (siguiente entregable de esta misma sesión).
3. Después: endpoints de la API (auth, productos, ventas, cancelaciones) y el arranque del frontend Angular con la pantalla de Punto de Venta.
