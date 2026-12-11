<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BusinessController;
use App\Http\Controllers\Api\CashClosingController;
use App\Http\Controllers\Api\CashOpeningController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ClientAuthController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\HeldSaleController;
use App\Http\Controllers\Api\MembershipController;
use App\Http\Controllers\Api\MembershipPlanController;
use App\Http\Controllers\Api\NoticeController;
use App\Http\Controllers\Api\PlatformController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PromotionController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

// --- Público ---
// throttle: freno contra adivinar contraseñas y contra registros en masa.
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
// Pública a propósito: un <img> no manda el header Authorization, y la
// foto de un producto no es información sensible. Ver ProductController::showPhoto().
Route::get('/products/{product}/photo', [ProductController::class, 'showPhoto']);
Route::get('/businesses/{business}/logo', [BusinessController::class, 'showLogo']);

// APP del cliente (fase 5, requerimiento B1): catálogo de negocios y la
// cuenta del cliente dentro de su papelería.
Route::get('/businesses', [BusinessController::class, 'index']);
Route::get('/businesses/{business}', [BusinessController::class, 'show']);
Route::post('/client/login', [ClientAuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/client/register', [ClientAuthController::class, 'register'])->middleware('throttle:5,1');

// --- APP del cliente con sesión: solo tokens de clientes (account:customer) ---
// Agendar (B2) y consultar su membresía (B3). Servicios y personal son los
// mismos que ve la agenda del negocio, ya filtrados a su papelería.
Route::middleware(['auth:sanctum', 'account:customer'])->prefix('client')->group(function () {
    Route::post('/logout', [ClientAuthController::class, 'logout']);
    Route::get('/me', [ClientAuthController::class, 'me']);
    // Fase 7: si la mensualidad de su papelería venció, todo lo demás responde 402.
    Route::middleware('subscription')->group(function () {
        Route::get('/services', [ServiceController::class, 'index']);
        Route::get('/staff', [UserController::class, 'staff']);
        Route::get('/slots', [ClientController::class, 'slots']);
        Route::get('/appointments', [ClientController::class, 'appointments']);
        Route::post('/appointments', [ClientController::class, 'book']);
        Route::get('/membership', [ClientController::class, 'membership']);
        // Fase 6 (B4): activar las notificaciones en este celular y ver las promociones.
        Route::post('/push-subscriptions', [ClientController::class, 'subscribe']);
        Route::get('/promotions', [ClientController::class, 'promotions']);
    });
});

// --- Requiere sesión del personal (token Sanctum de un trabajador) ---
// account:staff: un token de la APP del cliente no entra a nada de aquí.
Route::middleware(['auth:sanctum', 'account:staff'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Fase 7: panel del administrador de Lapicera (rol superadmin, sin negocio).
    Route::middleware('role:superadmin')->prefix('platform')->group(function () {
        Route::get('/overview', [PlatformController::class, 'overview']);
        Route::post('/codes', [PlatformController::class, 'issue']);
        Route::delete('/codes/{subscriptionCode}', [PlatformController::class, 'cancel']);
        Route::post('/businesses/{business}/renew', [PlatformController::class, 'renew']);
    });

    // Fase 7: con la mensualidad vencida, todo lo demás responde 402 (EnsureSubscriptionActive).
    Route::middleware('subscription')->group(function () {
        // Fase 8: activar en este celular los avisos del negocio (citas nuevas, existencias, avisos, etc.).
        Route::post('/push-subscriptions', [AuthController::class, 'subscribe']);

        // Categorías: cualquier usuario autenticado puede leerlas (se usan en el
        // Punto de Venta); solo un admin puede crear/editar/borrar.
        Route::get('/categories', [CategoryController::class, 'index']);
        Route::middleware('role:admin')->group(function () {
            Route::post('/categories', [CategoryController::class, 'store']);
            Route::put('/categories/{category}', [CategoryController::class, 'update']);
            Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);
        });

        // Productos: cajero y admin pueden buscar/leer (Punto de Venta); solo
        // admin administra el catálogo. Las rutas literales van ANTES de
        // "{product}" para que no las intercepte el route model binding.
        Route::get('/products', [ProductController::class, 'index']);
        Route::get('/products/alerts', [ProductController::class, 'alerts']);
        Route::get('/products/best-sellers', [ProductController::class, 'bestSellers']);
        Route::get('/products/barcode/{barcode}', [ProductController::class, 'findByBarcode']);
        Route::get('/products/next-sku', [ProductController::class, 'nextSkuPreview']);
        Route::get('/products/{product}', [ProductController::class, 'show']);
        Route::middleware('role:admin')->group(function () {
            Route::post('/products', [ProductController::class, 'store']);
            Route::post('/products/import', [ProductController::class, 'import']);
            Route::put('/products/{product}', [ProductController::class, 'update']);
            Route::post('/products/{product}/photo', [ProductController::class, 'photo']);
            Route::delete('/products/{product}', [ProductController::class, 'destroy']);
        });

        // Proveedores: cualquiera los lee (selector en el formulario de
        // Productos); solo admin los administra.
        Route::get('/suppliers', [SupplierController::class, 'index']);
        Route::middleware('role:admin')->group(function () {
            Route::post('/suppliers', [SupplierController::class, 'store']);
            Route::put('/suppliers/{supplier}', [SupplierController::class, 'update']);
            Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy']);
        });

        // Compras a proveedores: solo admin — es contabilidad interna, no algo
        // que un cajero necesite para vender.
        Route::middleware('role:admin')->group(function () {
            Route::get('/purchases', [PurchaseController::class, 'index']);
            Route::get('/purchases/report', [PurchaseController::class, 'report']);
            Route::get('/purchases/export', [PurchaseController::class, 'export']);
            Route::post('/purchases', [PurchaseController::class, 'store']);
        });

        // Clientes frecuentes: cajero y admin buscan/registran/ven saldo (el
        // alta y el descuento pasan en el mostrador); solo admin edita o
        // desactiva un registro ya existente.
        Route::get('/customers', [CustomerController::class, 'index']);
        Route::post('/customers', [CustomerController::class, 'store']);
        Route::get('/customers/{customer}/balance', [CustomerController::class, 'balance']);
        Route::middleware('role:admin')->group(function () {
            Route::put('/customers/{customer}', [CustomerController::class, 'update']);
            Route::delete('/customers/{customer}', [CustomerController::class, 'destroy']);
        });

        // Ventas: cajero y admin cobran, ven el historial y cancelan (una
        // cancelación es, en la práctica, cómo se hace un reembolso en el
        // mostrador — no tiene caso obligar a esperar al administrador). Las
        // rutas literales van ANTES de "{sale}" para que el route model binding
        // no intente buscar una venta con ese texto como id.
        Route::get('/sales', [SaleController::class, 'index']);
        Route::get('/sales/by-day', [SaleController::class, 'salesByDay']);
        Route::get('/sales/by-payment-method', [SaleController::class, 'byPaymentMethod']);
        // Exportar CSV: mismo acceso que leer el historial (cajero y admin), no
        // es información más sensible que la que ya se puede ver en pantalla.
        Route::get('/sales/export', [SaleController::class, 'export']);
        Route::middleware('role:admin')->group(function () {
            // Ranking por vendedor — desempeño individual, solo admin (igual
            // criterio que Compras a proveedores).
            Route::get('/sales/by-seller', [SaleController::class, 'bySeller']);
        });
        Route::get('/sales/{sale}', [SaleController::class, 'show']);
        Route::post('/sales', [SaleController::class, 'store']);
        Route::post('/sales/{sale}/cancel', [SaleController::class, 'cancel']);

        // Cierre de caja: cualquiera (cajero o admin) registra el corte de su
        // turno; el desglose de ventas por método de pago se recalcula siempre
        // en el servidor a partir del histórico de ventas, nunca se confía en
        // lo que mande el frontend (mismo criterio que el resto del sistema:
        // ver CashClosingController::store()). Mismo patrón de lectura que
        // Avisos: un cajero solo ve sus propios cortes, el admin ve todos — ver
        // CashClosingController::index().
        Route::get('/cash-closings/summary', [CashClosingController::class, 'summary']);
        Route::get('/cash-closings/export', [CashClosingController::class, 'export']);
        Route::get('/cash-closings', [CashClosingController::class, 'index']);
        Route::post('/cash-closings', [CashClosingController::class, 'store']);

        // Fondo con el que se abre la caja: se pide una sola vez al día (la
        // columna `date` de cash_openings es unique) — lo registra quien sea
        // el primero en entrar ese día, cajero o admin. El Shell lo consulta
        // al entrar; si ya existe, nadie más lo vuelve a ver pedido ese día.
        Route::get('/cash-openings/today', [CashOpeningController::class, 'today']);
        Route::post('/cash-openings', [CashOpeningController::class, 'store']);
        // Corregir un fondo inicial ya registrado (typo, o un valor de prueba
        // que se quedó registrado) — a diferencia de POST, SÍ sobrescribe.
        // Admin-only: es contabilidad interna, mismo criterio que Top
        // Vendedores/Compras.
        Route::middleware('role:admin')->group(function () {
            Route::put('/cash-openings', [CashOpeningController::class, 'update']);
        });

        // Ventas suspendidas: cualquier cajero guarda/recupera/descarta — el
        // cliente puede regresar en otro turno.
        Route::get('/held-sales', [HeldSaleController::class, 'index']);
        Route::get('/held-sales/export', [HeldSaleController::class, 'export']);
        Route::post('/held-sales', [HeldSaleController::class, 'store']);
        Route::delete('/held-sales/{heldSale}', [HeldSaleController::class, 'destroy']);

        // Avisos: cualquiera reporta (persona sospechosa, problema con un
        // cliente, artículo solicitado) o deja un aviso para todos si es admin.
        // Cualquiera lee — NoticeController::index() ya filtra: un cajero solo
        // ve los avisos que dejó el admin, nunca los de otros cajeros. Solo
        // admin borra.
        Route::get('/notices', [NoticeController::class, 'index']);
        Route::post('/notices', [NoticeController::class, 'store']);
        Route::middleware('role:admin')->group(function () {
            Route::delete('/notices/{notice}', [NoticeController::class, 'destroy']);
        });

        // Trabajadores: solo admin ve/administra usuarios del sistema.
        Route::middleware('role:admin')->group(function () {
            Route::get('/users', [UserController::class, 'index']);
            Route::post('/users', [UserController::class, 'store']);
            Route::put('/users/{user}', [UserController::class, 'update']);
            Route::delete('/users/{user}', [UserController::class, 'destroy']);
        });

        // Mi negocio (branding) y catálogo de servicios: cualquiera lee los
        // servicios; solo admin cambia la marca o el catálogo.
        Route::get('/services', [ServiceController::class, 'index']);
        Route::middleware('role:admin')->group(function () {
            Route::put('/business', [BusinessController::class, 'update']);
            Route::post('/business/logo', [BusinessController::class, 'logo']);
            Route::post('/services', [ServiceController::class, 'store']);
            Route::put('/services/{service}', [ServiceController::class, 'update']);
            Route::delete('/services/{service}', [ServiceController::class, 'destroy']);
        });

        // Agenda (requerimiento A4): cajero y admin ven las citas, agendan las
        // que llegan por teléfono o en mostrador, asignan al empleado que atiende
        // y llevan el estatus. /staff da solo id y nombre de los empleados.
        Route::get('/staff', [UserController::class, 'staff']);
        Route::get('/appointments', [AppointmentController::class, 'index']);
        Route::post('/appointments', [AppointmentController::class, 'store']);
        Route::put('/appointments/{appointment}', [AppointmentController::class, 'update']);

        // Membresías (requerimiento A3): planes, asignación y renovación — solo
        // admin. El Punto de Venta ve la membresía activa de un cliente en
        // /customers/{customer}/balance.
        Route::middleware('role:admin')->group(function () {
            Route::get('/membership-plans', [MembershipPlanController::class, 'index']);
            Route::post('/membership-plans', [MembershipPlanController::class, 'store']);
            Route::put('/membership-plans/{membershipPlan}', [MembershipPlanController::class, 'update']);
            Route::delete('/membership-plans/{membershipPlan}', [MembershipPlanController::class, 'destroy']);
            Route::get('/memberships', [MembershipController::class, 'index']);
            Route::post('/memberships', [MembershipController::class, 'store']);
        });

        // Promociones (fase 6, B4): el admin las manda a los celulares de sus clientes.
        Route::middleware('role:admin')->group(function () {
            Route::get('/promotions', [PromotionController::class, 'index']);
            Route::post('/promotions', [PromotionController::class, 'store']);
        });
    });
});
