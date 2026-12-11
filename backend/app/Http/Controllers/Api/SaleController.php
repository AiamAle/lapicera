<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Support\StaffNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleController extends Controller
{
    /**
     * Historial de ventas (pantalla "Ventas"). Filtros opcionales:
     * ?from=YYYY-MM-DD&to=YYYY-MM-DD&status=completada|cancelada&folio=texto
     */
    public function index(Request $request)
    {
        return Sale::query()
            ->with(['user:id,name', 'customer:id,name,customer_number'])
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('folio'), fn ($q, $f) => $q->where('folio', 'like', "%{$f}%"))
            ->orderByDesc('created_at')
            ->paginate(20);
    }

    /**
     * Totales de venta por día de los últimos N días (incluye hoy; ?days=7
     * por default, Reportes pide más). Solo cuenta ventas completadas — una
     * cancelada no debe verse como venta real. Rellena los días sin ventas
     * con 0 para que la gráfica no tenga huecos.
     */
    public function salesByDay(Request $request)
    {
        $days = max(1, min(90, (int) $request->query('days', 7)));
        $from = now()->subDays($days - 1)->startOfDay();

        $rows = Sale::query()
            ->selectRaw('date(created_at) as date, SUM(total) as total, COUNT(*) as count')
            ->where('status', 'completada')
            ->where('created_at', '>=', $from)
            ->groupBy('date')
            ->get()
            ->keyBy('date');

        return collect(range($days - 1, 0))->map(function ($daysAgo) use ($rows) {
            $date = now()->subDays($daysAgo)->format('Y-m-d');
            $row = $rows->get($date);

            return [
                'date' => $date,
                'total' => $row ? (float) $row->total : 0.0,
                'count' => $row ? (int) $row->count : 0,
            ];
        })->values();
    }

    /**
     * Desglose de ventas por método de pago en los últimos N días
     * (?days=30 por default), para la gráfica de Reportes.
     */
    public function byPaymentMethod(Request $request)
    {
        $days = max(1, min(365, (int) $request->query('days', 30)));
        $from = now()->subDays($days - 1)->startOfDay();

        return Sale::query()
            ->selectRaw('payment_method, SUM(total) as total, COUNT(*) as count')
            ->where('status', 'completada')
            ->where('created_at', '>=', $from)
            ->groupBy('payment_method')
            ->get()
            ->map(fn ($row) => [
                'payment_method' => $row->payment_method,
                'total' => (float) $row->total,
                'count' => (int) $row->count,
            ]);
    }

    /**
     * Total vendido por cada cajero (?from=&to=, ambos opcionales — sin
     * ellos es "todo el histórico"). Alimenta la pantalla "Top Vendedores"
     * para reconocer a quien más vendió. Protegida con role:admin en
     * routes/api.php: es información de desempeño individual, no algo que
     * un cajero necesite ver de sus compañeros (igual criterio que
     * Compras a proveedores, "es contabilidad interna").
     */
    public function bySeller(Request $request)
    {
        return Sale::query()
            ->join('users', 'users.id', '=', 'sales.user_id')
            ->where('sales.status', 'completada')
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('sales.created_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('sales.created_at', '<=', $d))
            ->groupBy('users.id', 'users.name')
            ->selectRaw('users.id, users.name, SUM(sales.total) as total, COUNT(*) as count')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'name' => $row->name,
                'total' => (float) $row->total,
                'count' => (int) $row->count,
            ]);
    }

    /**
     * Exporta el historial de ventas a CSV (?from=&to=, igual filtro que el
     * historial normal) — Excel lo abre directo. Antepone BOM UTF-8 para
     * que los acentos/ñ no salgan mal en Excel. CSV en vez de un .xlsx de
     * verdad: Excel lo abre exactamente igual y no hace falta agregar una
     * librería nueva solo para esto.
     */
    public function export(Request $request)
    {
        $sales = Sale::query()
            ->with(['user:id,name', 'customer:id,name'])
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->orderBy('created_at')
            ->get();

        $filename = 'ventas_'.now()->format('Y-m-d_His').'.csv';

        return response()->streamDownload(function () use ($sales) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Folio', 'Fecha', 'Cajero', 'Cliente', 'Subtotal', 'Descuento', 'Total', 'Método de pago', 'Estado']);
            foreach ($sales as $sale) {
                fputcsv($out, [
                    $sale->folio,
                    $sale->created_at->format('d/m/Y H:i'),
                    $sale->user->name ?? '—',
                    $sale->customer->name ?? '—',
                    $sale->subtotal,
                    // Suma de los dos tipos de descuento (promoción + por
                    // producto) — la columna ya era genérica "Descuento",
                    // sin desglosar.
                    round((float) $sale->discount_total + (float) $sale->wholesale_discount_total, 2),
                    $sale->total,
                    $sale->payment_method,
                    $sale->status,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Detalle completo de una venta — alimenta tanto el historial como el
     * Visor de Comprobante (ticket) para reimpresión.
     */
    public function show(Sale $sale)
    {
        return $sale->load(['items.product', 'user:id,name', 'cancelledByUser:id,name', 'customer:id,name,customer_number']);
    }

    /**
     * Cobra una venta: valida stock, calcula IVA, descuenta inventario y
     * registra cada movimiento en stock_movements. Todo o nada.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            // A pedido: reemplaza el descuento fijo por mayoreo (5%/12% según
            // cantidad) — ahora el cajero elige, producto por producto, un
            // descuento de 0-100% con la barra deslizable del carrito.
            'items.*.discount_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'payment_method' => ['required', 'in:efectivo,tarjeta,transferencia'],
            'amount_received' => ['required_if:payment_method,efectivo', 'nullable', 'numeric', 'min:0'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'apply_loyalty_discount' => ['sometimes', 'boolean'],
        ]);

        [$sale, $lowStock] = DB::transaction(function () use ($data, $request) {
            $subtotal = 0;
            $taxTotal = 0;
            $productDiscountTotal = 0;
            $lines = [];

            // Un solo query para bloquear TODOS los productos del carrito,
            // en vez de uno por línea — con carritos grandes (muchos
            // productos distintos) esto es lo que más se sentía lento.
            $productIds = collect($data['items'])->pluck('product_id')->unique();
            $products = Product::whereIn('id', $productIds)->lockForUpdate()->get()->keyBy('id');
            $stockBefore = $products->map(fn (Product $product) => $product->stock);

            foreach ($data['items'] as $item) {
                $product = $products->get($item['product_id']);

                // Ya se validó que el id existe (exists:products,id), pero
                // pudo borrarse justo entre la validación y este bloqueo —
                // más claro que un error 500 crudo si eso llegara a pasar.
                if (! $product) {
                    throw ValidationException::withMessages([
                        'items' => 'Uno de los productos ya no existe.',
                    ]);
                }

                if ($product->stock < $item['quantity']) {
                    throw ValidationException::withMessages([
                        'items' => "No hay suficiente stock de \"{$product->name}\" (disponible: {$product->stock}).",
                    ]);
                }

                $lineSubtotal = round($product->sale_price * $item['quantity'], 2);
                $subtotal += $lineSubtotal;

                // El precio de venta ya trae el IVA incluido (no se cobra
                // aparte en el mostrador) — aquí solo se desglosa cuánto de
                // ese precio ya es impuesto, para que el ticket lo muestre.
                $taxRate = (float) $product->tax_rate;
                $lineTax = $taxRate > 0 ? round($lineSubtotal - $lineSubtotal / (1 + $taxRate), 2) : 0;
                $taxTotal += $lineTax;

                // Descuento por producto (a pedido): 0-100% elegido en el
                // carrito con la barra deslizable de esa línea — nunca se
                // confía en el monto, solo en el porcentaje, y se recalcula
                // aquí sobre el precio real del producto.
                $discountPercent = (float) ($item['discount_percent'] ?? 0);
                $lineDiscount = round($lineSubtotal * $discountPercent / 100, 2);
                $productDiscountTotal += $lineDiscount;

                $lines[] = [
                    'product' => $product,
                    'quantity' => $item['quantity'],
                    'unit_price' => $product->sale_price,
                    'subtotal' => $lineSubtotal,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $lineTax,
                    'discount_percent' => $discountPercent,
                    'discount_amount' => $lineDiscount,
                ];
            }

            // Descuento por promoción de cliente frecuente: se recalcula
            // aquí mismo, nunca se confía en un monto mandado por el
            // frontend — igual que el resto de los totales.
            $discountTotal = 0;
            $customer = null;
            if (! empty($data['customer_id'])) {
                $customer = Customer::findOrFail($data['customer_id']);
                if (! empty($data['apply_loyalty_discount'])) {
                    $available = $customer->loyaltyBalance()['available'];
                    $discountTotal = min($available, $subtotal);
                }
            }

            // $taxTotal ya viene incluido dentro de $subtotal (ver arriba) —
            // sumarlo aquí otra vez cobraría el IVA dos veces.
            $total = round($subtotal - $discountTotal - $productDiscountTotal, 2);

            $amountReceived = $data['payment_method'] === 'efectivo' ? $data['amount_received'] : null;

            if ($amountReceived !== null && $amountReceived < $total) {
                throw ValidationException::withMessages([
                    'amount_received' => 'El monto recibido es menor al total de la venta.',
                ]);
            }

            $sale = Sale::create([
                'folio' => 'TEMP',
                'user_id' => $request->user()->id,
                'customer_id' => $customer?->id,
                'subtotal' => $subtotal,
                'tax_total' => $taxTotal,
                'discount_total' => $discountTotal,
                // Columna heredada de cuando esto era el descuento fijo por
                // mayoreo — se conserva el nombre para no tocar el esquema
                // ni las ventas ya registradas; ahora guarda la suma de los
                // descuentos por producto (ver items.*.discount_percent).
                'wholesale_discount_total' => $productDiscountTotal,
                'total' => $total,
                // Saldo de cliente frecuente: con membresía gana al instante la mitad de su descuento.
                'loyalty_earned' => $customer ? round($total * $customer->earnPercent() / 100, 2) : 0,
                'payment_method' => $data['payment_method'],
                'amount_received' => $amountReceived,
                'change_given' => $amountReceived !== null ? round($amountReceived - $total, 2) : null,
                'status' => 'completada',
            ]);

            $sale->update(['folio' => sprintf('VTA-%s-%04d', now()->year, $sale->id)]);

            // Igual que arriba: un solo INSERT para todas las líneas y otro
            // para los movimientos de inventario, en vez de dos por línea.
            // El stock sí se descuenta uno por uno (cada producto cambia un
            // monto distinto), pero ya no carga con crear+guardar un modelo
            // completo por línea.
            $now = now();
            $saleItemRows = [];
            $stockMovementRows = [];

            foreach ($lines as $line) {
                $saleItemRows[] = [
                    'sale_id' => $sale->id,
                    'product_id' => $line['product']->id,
                    'product_name' => $line['product']->name,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'subtotal' => $line['subtotal'],
                    'tax_rate' => $line['tax_rate'],
                    'tax_amount' => $line['tax_amount'],
                    'discount_percent' => $line['discount_percent'],
                    'discount_amount' => $line['discount_amount'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $stockMovementRows[] = [
                    'product_id' => $line['product']->id,
                    'type' => 'venta',
                    'quantity_change' => -$line['quantity'],
                    'sale_id' => $sale->id,
                    'user_id' => $request->user()->id,
                    'created_at' => $now,
                ];

                $line['product']->decrement('stock', $line['quantity']);
            }

            SaleItem::insert($saleItemRows);
            StockMovement::insert($stockMovementRows);

            // Fase 8: los que con esta venta llegaron a su mínimo o se acabaron (un aviso por cada vez que pasa).
            $crossed = fn (Product $product, int $limit) => $stockBefore[$product->id] > $limit && $product->stock <= $limit;
            $lowStock = $products->filter(fn (Product $product) => $crossed($product, (int) $product->min_stock) || $crossed($product, 0));

            return [$sale, $lowStock];
        });

        $this->notifyAfterSale($sale, $lowStock, $request->user()->business_id);

        return response()->json($sale->load(['items', 'user:id,name', 'customer:id,name,customer_number']), 201);
    }

    /** Fase 8: ya guardada la venta, el saldo ganado al celular del cliente y lo que se está acabando al del dueño. */
    private function notifyAfterSale(Sale $sale, Collection $lowStock, int $businessId): void
    {
        $customer = $sale->customer;
        if ($customer && $sale->loyalty_earned > 0 && $customer->pushSubscriptions()->exists()) {
            $earned = number_format((float) $sale->loyalty_earned, 2);
            $available = number_format($customer->loyaltyBalance()['available'], 2);
            $customer->notifyPush("Ganaste \${$earned} de saldo con tu compra. Ya tienes \${$available} para tu próxima compra.", '/membresia');
        }

        if ($lowStock->isNotEmpty()) {
            $names = $lowStock->map(fn (Product $product) => $product->stock <= 0
                ? "{$product->name} (se acabó)"
                : "{$product->name} (quedan {$product->stock})")->values();
            $more = $names->count() > 3 ? ' y '.($names->count() - 3).' más' : '';
            StaffNotifier::send(
                $businessId,
                $names->count() === 1 ? 'Producto por agotarse' : 'Productos por agotarse',
                $names->take(3)->implode(' · ').$more,
                '/alertas',
            );
        }
    }

    /**
     * Cancela una venta completada y regresa automáticamente los artículos
     * al inventario — es como se hace un reembolso desde el mostrador.
     * Disponible para cajero y admin (ver routes/api.php); quién la hizo
     * queda registrado en cancelled_by y en el StockMovement de cada
     * artículo, así que sigue habiendo rastro de auditoría por más que ya
     * no sea exclusiva del administrador.
     */
    public function cancel(Request $request, Sale $sale)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        if ($sale->status !== 'completada') {
            throw ValidationException::withMessages([
                'status' => 'Esta venta ya está cancelada.',
            ]);
        }

        DB::transaction(function () use ($sale, $data, $request) {
            $now = now();
            $stockMovementRows = [];

            foreach ($sale->items as $item) {
                $item->product()->lockForUpdate()->increment('stock', $item->quantity);

                $stockMovementRows[] = [
                    'product_id' => $item->product_id,
                    'type' => 'cancelacion',
                    'quantity_change' => $item->quantity,
                    'sale_id' => $sale->id,
                    'user_id' => $request->user()->id,
                    'notes' => $data['reason'],
                    'created_at' => $now,
                ];
            }

            StockMovement::insert($stockMovementRows);

            $sale->update([
                'status' => 'cancelada',
                'cancelled_at' => now(),
                'cancelled_by' => $request->user()->id,
                'cancel_reason' => $data['reason'],
            ]);
        });

        return $sale->fresh(['items', 'user:id,name', 'cancelledByUser:id,name', 'customer:id,name,customer_number']);
    }
}
