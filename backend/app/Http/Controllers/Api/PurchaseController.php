<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseController extends Controller
{
    /**
     * Historial de compras a proveedores (opcional ?supplier_id=).
     */
    public function index(Request $request)
    {
        return Purchase::query()
            ->with(['supplier:id,name', 'createdBy:id,name'])
            ->when($request->query('supplier_id'), fn ($q, $id) => $q->where('supplier_id', $id))
            ->orderByDesc('purchase_date')
            ->paginate(20);
    }

    /**
     * Registra una compra a un proveedor: valida los productos, calcula el
     * desglose por tasa de IVA (16%/0%, según la tasa de cada producto),
     * sube el stock y actualiza el costo de compra. Todo o nada, igual que
     * una venta.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            // Acotado al negocio: exists normal consulta la tabla completa, y el
            // reporte mostraría el nombre del proveedor de otro negocio.
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('business_id', $request->user()->business_id)],
            'purchase_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            // Conceptos estilo CFDI (ver migración add_cfdi_fields_to_purchase_items_table).
            'items.*.clave_sat' => ['nullable', 'string', 'max:20'],
            'items.*.identificacion' => ['nullable', 'string', 'max:100'],
            'items.*.clave_unidad' => ['nullable', 'string', 'max:10'],
            'items.*.unidad' => ['nullable', 'string', 'max:50'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.is_tax_object' => ['sometimes', 'boolean'],
        ]);

        $purchase = DB::transaction(function () use ($data, $request) {
            $subtotal16 = 0;
            $subtotal0 = 0;
            $lines = [];

            foreach ($data['items'] as $item) {
                $product = Product::where('id', $item['product_id'])->lockForUpdate()->firstOrFail();
                $discount = round($item['discount'] ?? 0, 2);
                $grossSubtotal = round($item['unit_cost'] * $item['quantity'], 2);

                if ($discount > $grossSubtotal) {
                    throw ValidationException::withMessages([
                        'items' => "El descuento de \"{$product->name}\" no puede ser mayor al importe de la línea.",
                    ]);
                }

                // "Importe" (cantidad × costo unitario) menos el "Descuento"
                // del concepto — igual que en una factura CFDI real.
                $lineSubtotal = round($grossSubtotal - $discount, 2);
                $taxRate = (float) $product->tax_rate;
                // Mismo cálculo "hacia atrás" que sale_items.tax_amount: el
                // costo ya trae el IVA incluido, esto es solo el desglose.
                $taxAmount = $taxRate > 0 ? round($lineSubtotal - $lineSubtotal / (1 + $taxRate), 2) : 0;

                if ($taxRate > 0) {
                    $subtotal16 += $lineSubtotal;
                } else {
                    $subtotal0 += $lineSubtotal;
                }

                $lines[] = [
                    'product' => $product,
                    'quantity' => $item['quantity'],
                    'unit_cost' => $item['unit_cost'],
                    'subtotal' => $lineSubtotal,
                    'discount' => $discount,
                    'tax_amount' => $taxAmount,
                    'clave_sat' => $item['clave_sat'] ?? null,
                    'identificacion' => $item['identificacion'] ?? null,
                    'clave_unidad' => $item['clave_unidad'] ?? null,
                    'unidad' => $item['unidad'] ?? null,
                    'is_tax_object' => $item['is_tax_object'] ?? true,
                ];
            }

            $purchase = Purchase::create([
                'supplier_id' => $data['supplier_id'],
                'purchase_date' => $data['purchase_date'],
                'notes' => $data['notes'] ?? null,
                'subtotal_16' => round($subtotal16, 2),
                'subtotal_0' => round($subtotal0, 2),
                'total' => round($subtotal16 + $subtotal0, 2),
                'created_by' => $request->user()->id,
            ]);

            foreach ($lines as $line) {
                PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'product_id' => $line['product']->id,
                    'product_name' => $line['product']->name,
                    'tax_rate' => $line['product']->tax_rate,
                    'quantity' => $line['quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'subtotal' => $line['subtotal'],
                    'discount' => $line['discount'],
                    'tax_amount' => $line['tax_amount'],
                    'clave_sat' => $line['clave_sat'],
                    'identificacion' => $line['identificacion'],
                    'clave_unidad' => $line['clave_unidad'],
                    'unidad' => $line['unidad'],
                    'is_tax_object' => $line['is_tax_object'],
                ]);

                // Comprar a un proveedor SÍ mueve el inventario (a
                // diferencia de una venta suspendida): sube el stock y
                // refresca el costo de compra al precio real pagado.
                $line['product']->increment('stock', $line['quantity']);
                $line['product']->update(['purchase_price' => $line['unit_cost']]);

                StockMovement::create([
                    'product_id' => $line['product']->id,
                    'type' => 'entrada',
                    'quantity_change' => $line['quantity'],
                    'user_id' => $request->user()->id,
                    'notes' => "Compra #{$purchase->id}",
                ]);
            }

            return $purchase;
        });

        return response()->json($purchase->load(['items', 'supplier:id,name']), 201);
    }

    /**
     * Reporte mensual/anual por proveedor: ?year=2026 (todo el año) o
     * ?year=2026&month=8 (solo agosto). Es exactamente lo que se pidió:
     * cuánto se le compró a cada proveedor, separado por tasa de IVA.
     */
    public function report(Request $request)
    {
        $year = (int) $request->query('year', now()->year);
        $month = $request->query('month');

        return Purchase::query()
            ->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->whereYear('purchase_date', $year)
            ->when($month, fn ($q, $m) => $q->whereMonth('purchase_date', (int) $m))
            ->groupBy('suppliers.id', 'suppliers.name')
            ->selectRaw('suppliers.id as supplier_id, suppliers.name as supplier_name,
                SUM(purchases.subtotal_16) as subtotal_16,
                SUM(purchases.subtotal_0) as subtotal_0,
                SUM(purchases.total) as total')
            ->orderBy('suppliers.name')
            ->get();
    }

    /**
     * Exporta a CSV el detalle de compras del periodo (mismo filtro
     * año/mes que el reporte de arriba) — a pedido, para que los campos
     * CFDI capturados en "Registrar compra" (Clave SAT, Unidad, etc., ver
     * migración add_cfdi_fields_to_purchase_items_table) por fin se puedan
     * VER en algún lado, no solo quedarse guardados en la base de datos.
     * Una fila por producto/línea de cada compra. Mismo patrón que
     * SaleController::export() (CSV con BOM en vez de un .xlsx real).
     */
    public function export(Request $request)
    {
        $year = (int) $request->query('year', now()->year);
        $month = $request->query('month');

        $purchases = Purchase::query()
            ->with(['supplier:id,name', 'items'])
            ->whereYear('purchase_date', $year)
            ->when($month, fn ($q, $m) => $q->whereMonth('purchase_date', (int) $m))
            ->orderBy('purchase_date')
            ->get();

        $filename = 'compras_'.now()->format('Y-m-d_His').'.csv';

        return response()->streamDownload(function () use ($purchases) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Proveedor', 'Fecha', 'Producto', 'Cantidad', 'Costo unitario', 'Descuento', 'Subtotal',
                'Clave SAT', 'No. identificación', 'Clave unidad', 'Unidad', 'Objeto de impuesto',
                'Tasa IVA', 'IVA', 'Notas de la compra',
            ]);
            foreach ($purchases as $purchase) {
                foreach ($purchase->items as $item) {
                    fputcsv($out, [
                        $purchase->supplier->name ?? '—',
                        $purchase->purchase_date->format('d/m/Y'),
                        $item->product_name,
                        $item->quantity,
                        $item->unit_cost,
                        $item->discount,
                        $item->subtotal,
                        $item->clave_sat ?? '',
                        $item->identificacion ?? '',
                        $item->clave_unidad ?? '',
                        $item->unidad ?? '',
                        $item->is_tax_object ? 'Sí' : 'No',
                        round((float) $item->tax_rate * 100).'%',
                        $item->tax_amount,
                        $purchase->notes ?? '',
                    ]);
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
