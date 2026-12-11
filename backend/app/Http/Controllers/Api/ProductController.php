<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\SaleItem;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    /**
     * Lista/búsqueda de productos para las pantallas de Inventario y Productos.
     * Filtros: ?search=&category_id=&department=&status=agotado|bajo|suficiente
     */
    public function index(Request $request)
    {
        // A pedido: recuperar una venta suspendida pedía los productos UNO
        // POR UNO (un GET por línea del carrito, todos en paralelo). Con
        // carritos de 20-30+ productos distintos eso saturaba el navegador
        // y el servidor de desarrollo (que atiende una petición a la vez) —
        // por eso "se traba" o de plano el carrito llegaba vacío (bastaba
        // que UNA fallara para que la recuperación completa se cancelara).
        // Aquí se piden todos de un solo jalón, mismo patrón whereIn() que
        // ya se usa en HeldSaleController/SaleController.
        if ($ids = $request->query('ids')) {
            return Product::with(['category', 'supplier'])
                ->whereIn('id', explode(',', $ids))
                ->get();
        }

        $search = $request->query('search');

        $products = Product::query()
            ->with(['category', 'supplier'])
            ->where('active', true)
            ->when($search, function ($q, $search) {
                $q->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('barcode', $search)
                        ->orWhere('sku', 'like', "%{$search}%");
                });
            })
            ->when($request->query('category_id'), fn ($q, $id) => $q->where('category_id', $id))
            ->when($request->query('department'), fn ($q, $dept) => $q->whereHas('category', fn ($q) => $q->where('department', $dept)))
            ->orderBy('name')
            // A pedido: con el catálogo grande (5000+ productos de prueba, o
            // el real conforme crezca) una búsqueda de pocas letras en el
            // Punto de Venta podía traer cientos/miles de coincidencias — y
            // el navegador se trababa tratando de dibujar esa lista completa
            // (por eso "se quedaba trabado en el buscador": el clic en
            // Cobrar/+/- sí llegaba, pero el hilo de JavaScript seguía
            // ocupado dibujando el listado enorme). Se limita a los primeros
            // 20 solo cuando hay texto de búsqueda — Productos/Inventario
            // siguen trayendo el catálogo completo (no mandan "search").
            ->when($search, fn ($q) => $q->limit(20))
            ->get();

        if ($status = $request->query('status')) {
            $products = $products->filter(fn (Product $p) => $p->stockStatus() === $status)->values();
        }

        return $products;
    }

    /**
     * Búsqueda puntual por código de barras — la usa el Punto de Venta
     * cada vez que el lector USB "teclea" un código en el buscador.
     * GET /api/products/barcode/{barcode}
     */
    public function findByBarcode(string $barcode)
    {
        $product = Product::where('barcode', $barcode)->where('active', true)->first();

        if (! $product) {
            return response()->json(['message' => 'Producto no encontrado.'], 404);
        }

        return $product->load('category');
    }

    /**
     * Productos con stock bajo o agotado, para la pantalla de Alertas.
     */
    public function alerts()
    {
        return Product::query()
            ->with('category')
            ->where('active', true)
            ->whereColumn('stock', '<=', 'min_stock')
            ->orderBy('stock')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'barcode' => $p->barcode,
                'category' => $p->category->name,
                'stock' => $p->stock,
                'min_stock' => $p->min_stock,
                'status' => $p->stockStatus(),
                'image_url' => $p->image_url,
            ]);
    }

    /**
     * Productos más vendidos, opcionalmente filtrado por departamento
     * (?department=consumibles) — usa la ventana de Consumibles/Calcetería
     * y la pantalla de Reportes. Solo cuenta ventas completadas.
     */
    public function bestSellers(Request $request)
    {
        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            // sale_items no lleva business_id (ver migración add_multi_tenancy):
            // aquí el filtro por negocio va a mano, sobre la venta.
            ->where('sales.business_id', $request->user()->business_id)
            ->where('sales.status', 'completada')
            ->when($request->query('department'), fn ($q, $dept) => $q->where('categories.department', $dept))
            ->groupBy('products.id', 'products.name')
            ->selectRaw('products.id, products.name,
                SUM(sale_items.quantity) as total_quantity,
                SUM(sale_items.subtotal) as total_revenue')
            ->orderByDesc('total_quantity')
            ->limit((int) $request->query('limit', 10))
            ->get();
    }

    /**
     * SKU que le tocaría al siguiente producto — a pedido, para que se
     * vea precargado en el formulario de "Registrar producto" (antes solo
     * se rellenaba solo si se dejaba vacío, pero el dueño lo sigue
     * escribiendo a mano por costumbre). Sigue editable: si se cambia, se
     * respeta lo que se escriba, igual que en store().
     */
    public function nextSkuPreview()
    {
        return response()->json(['sku' => $this->nextSku()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        if (empty($data['sku'])) {
            $data['sku'] = $this->nextSku();
        }

        return response()->json(Product::create($data)->load(['category', 'supplier']), 201);
    }

    /**
     * Siguiente SKU autonumérico: toma el SKU numérico más alto que ya
     * existe (a pedido, ahorita van en "123") y le suma 1, con relleno de
     * ceros a 3 dígitos (crece solo si hace falta, ej. 1000 en adelante).
     * Si se escribe un SKU a mano, ese se respeta — esto solo llena el
     * campo cuando se deja vacío.
     * ponytail: sin lock de fila (dos altas en el mismo instante podrían
     * repetir número) — para el volumen de una papelería no hace falta
     * más; si algún día es un problema real, envolver en DB::transaction()
     * con lockForUpdate(), como ya se hace en PurchaseController.
     */
    private function nextSku(): string
    {
        $max = Product::query()->pluck('sku')->map(fn ($sku) => (int) $sku)->max() ?? 0;

        return sprintf('%03d', $max + 1);
    }

    public function show(Product $product)
    {
        return $product->load(['category', 'supplier']);
    }

    public function update(Request $request, Product $product)
    {
        // isUpdate=true → los campos se validan solo si vienen en el request
        // (Ej. la pantalla de Alertas manda nada más {"stock": 20} para
        // reabastecer, sin repetir todo el formulario del producto).
        $data = $this->validated($request, $product->id, isUpdate: true);
        $product->update($data);

        return $product->load(['category', 'supplier']);
    }

    /**
     * Sube o reemplaza la foto de un producto. Va en un endpoint aparte del
     * PUT normal (que sigue siendo JSON) porque PHP no procesa archivos en
     * un PUT multipart — así el formulario de texto no se complica.
     * POST /api/products/{product}/photo
     */
    public function photo(Request $request, Product $product)
    {
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ]);

        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }

        $product->update([
            'image_path' => $request->file('photo')->store('products', 'public'),
        ]);

        return $product->load(['category', 'supplier']);
    }

    /**
     * Sirve el archivo de la foto directamente desde Laravel — a propósito
     * NO depende de "php artisan storage:link" (symlink que en Windows
     * falla sin permisos de administrador; era la causa real de "sube la
     * foto pero no se ve"). Pública aposta y fuera de auth:sanctum: un
     * <img> no manda el header Authorization, y la foto no es información
     * sensible.
     * GET /api/products/{product}/photo
     */
    public function showPhoto(Product $product)
    {
        if (! $product->image_path || ! Storage::disk('public')->exists($product->image_path)) {
            abort(404);
        }

        return Storage::disk('public')->response($product->image_path);
    }

    /**
     * Importa productos desde el Excel que arma el dueño — el frontend ya
     * parseó el archivo (columnas: nombre, codigo_barras, sku, categoria,
     * proveedor, precio_compra, precio_venta, iva, existencias,
     * stock_minimo) y manda cada fila como JSON. Aquí NO se usa una sola
     * validación de todo el request: una fila mala no debe tumbar el
     * import completo, así que cada fila se valida por separado y sigue
     * con las demás — el resultado es un resumen (creados/actualizados/
     * errores por fila), no un 422 de golpe.
     * POST /api/products/import
     */
    public function import(Request $request)
    {
        $request->validate(['rows' => ['required', 'array', 'min:1']]);

        $created = 0;
        $updated = 0;
        $errors = [];

        foreach ($request->input('rows') as $row) {
            if (! is_array($row)) {
                $errors[] = ['row' => '?', 'message' => 'Fila inválida.'];

                continue;
            }

            $rowNum = $row['row'] ?? '?';

            $validator = Validator::make($row, [
                'name' => ['required', 'string', 'max:255'],
                'barcode' => ['nullable', 'string', 'max:64'],
                'sku' => ['nullable', 'string', 'max:64'],
                'category' => ['required', 'string'],
                'supplier' => ['nullable', 'string'],
                'purchase_price' => ['required', 'numeric', 'min:0'],
                'sale_price' => ['required', 'numeric', 'min:0'],
                'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:1'],
                'stock' => ['nullable', 'integer', 'min:0'],
                'min_stock' => ['nullable', 'integer', 'min:0'],
            ]);

            if ($validator->fails()) {
                $errors[] = ['row' => $rowNum, 'message' => implode(' ', $validator->errors()->all())];

                continue;
            }

            $data = $validator->validated();

            // Categoría por nombre, sin distinguir mayúsculas/minúsculas — si
            // no existe, la fila no se adivina: se reporta el error para que
            // el dueño corrija el Excel o la categoría (ver el listado que
            // ahora vive en CategorySeeder / la migración de agosto 2026).
            $category = Category::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['category']))])->first();
            if (! $category) {
                $errors[] = ['row' => $rowNum, 'message' => "La categoría \"{$data['category']}\" no existe."];

                continue;
            }

            // Proveedor es opcional en Product — si no coincide ningún
            // nombre, la fila NO se rechaza, solo se importa sin proveedor.
            $supplierId = null;
            if (! empty($data['supplier'])) {
                $supplier = Supplier::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['supplier']))])->first();
                $supplierId = $supplier?->id;
            }

            $payload = [
                'category_id' => $category->id,
                'supplier_id' => $supplierId,
                'name' => $data['name'],
                'barcode' => $data['barcode'] ?? null,
                'sku' => $data['sku'] ?? null,
                'purchase_price' => $data['purchase_price'],
                'sale_price' => $data['sale_price'],
                'tax_rate' => $data['tax_rate'] ?? 0.16,
                'stock' => $data['stock'] ?? 0,
                'min_stock' => $data['min_stock'] ?? 0,
                'active' => true,
            ];

            try {
                // Upsert por código de barras o SKU (lo que traiga la fila) —
                // así el mismo Excel sirve tanto para dar de alta productos
                // nuevos como para actualizar precio/stock de los que ya
                // existen, sin duplicar.
                $product = null;
                if (! empty($data['barcode'])) {
                    $product = Product::where('barcode', $data['barcode'])->first();
                }
                if (! $product && ! empty($data['sku'])) {
                    $product = Product::where('sku', $data['sku'])->first();
                }

                if ($product) {
                    $product->update($payload);
                    $updated++;
                } else {
                    Product::create($payload);
                    $created++;
                }
            } catch (\Throwable $e) {
                $errors[] = [
                    'row' => $rowNum,
                    'message' => 'No se pudo guardar: revisa que el código de barras o SKU no estén repetidos en el archivo.',
                ];
            }
        }

        return response()->json(compact('created', 'updated', 'errors'));
    }

    /**
     * "Eliminar" un producto lo desactiva en lugar de borrarlo: si ya tiene
     * ventas asociadas, un borrado real rompería el historial de tickets.
     */
    public function destroy(Product $product)
    {
        $product->update(['active' => false]);

        return response()->json(null, 204);
    }

    private function validated(Request $request, ?int $productId = null, bool $isUpdate = false): array
    {
        $req = $isUpdate ? 'sometimes' : 'required';
        // Las reglas exists/unique consultan la tabla completa, sin el filtro
        // por negocio — se acotan aquí para no colgarse de la categoría o
        // proveedor de otro negocio, y para que dos negocios puedan usar el
        // mismo código de barras.
        $businessId = $request->user()->business_id;

        return $request->validate([
            'category_id' => [$req, Rule::exists('categories', 'id')->where('business_id', $businessId)],
            'supplier_id' => ['nullable', Rule::exists('suppliers', 'id')->where('business_id', $businessId)],
            'name' => [$req, 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products')->where('business_id', $businessId)->ignore($productId)],
            'sku' => ['nullable', 'string', 'max:64', Rule::unique('products')->where('business_id', $businessId)->ignore($productId)],
            'purchase_price' => [$req, 'numeric', 'min:0'],
            'sale_price' => [$req, 'numeric', 'min:0'],
            'tax_rate' => [$req, 'numeric', 'min:0', 'max:1'],
            'stock' => [$req, 'integer', 'min:0'],
            'min_stock' => [$req, 'integer', 'min:0'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }
}
