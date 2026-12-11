<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HeldSale;
use App\Models\Product;
use Illuminate\Http\Request;

class HeldSaleController extends Controller
{
    /**
     * Lista de ventas suspendidas (cualquier cajero puede ver y recuperar
     * la de otro turno). Enriquece cada línea con nombre/precio actual del
     * producto para que la lista se pueda leer sin ir a buscar nada más.
     */
    public function index()
    {
        // Solo las pendientes — las recuperadas/descartadas ya no son
        // "suspendidas", quedan disponibles nada más en export() (historial).
        $held = HeldSale::with('user:id,name')->where('status', 'activa')->orderByDesc('created_at')->get();

        $productIds = $held->pluck('items')->flatten(1)->pluck('product_id')->unique();
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

        return $held->map(function (HeldSale $hs) use ($products) {
            $items = collect($hs->items)->map(function ($item) use ($products) {
                $p = $products->get($item['product_id']);

                return [
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'name' => $p?->name ?? 'Producto ya no disponible',
                    'unit_price' => $p ? (float) $p->sale_price : 0,
                ];
            });

            return [
                'id' => $hs->id,
                'reference_name' => $hs->reference_name,
                'note' => $hs->note,
                'items' => $items,
                'total_estimate' => round($items->sum(fn ($i) => $i['unit_price'] * $i['quantity']), 2),
                'created_by' => $hs->user?->name,
                'created_at' => $hs->created_at,
            ];
        });
    }

    /**
     * Guarda el carrito actual del Punto de Venta como suspendido. No
     * valida stock ni lo aparta — es nada más un carrito guardado hasta que
     * el cliente pase a pagar de verdad.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'reference_name' => ['required', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $heldSale = HeldSale::create([
            'reference_name' => $data['reference_name'],
            'note' => $data['note'] ?? null,
            'items' => $data['items'],
            'created_by' => $request->user()->id,
        ]);

        return response()->json($heldSale, 201);
    }

    /**
     * Resuelve una venta suspendida — ya sea porque se recuperó y se cobró
     * (el frontend llama esto ANTES de navegar al POS, para que nadie más la
     * tome a la vez) o porque el cliente ya no la quiso. Antes esto borraba
     * la fila; ahora se conserva con su estado final para el historial
     * exportable (ver export()).
     */
    public function destroy(Request $request, HeldSale $heldSale)
    {
        $status = $request->input('status', 'descartada');
        if (! in_array($status, ['recuperada', 'descartada'], true)) {
            $status = 'descartada';
        }

        $heldSale->update(['status' => $status, 'resolved_at' => now()]);

        return response()->json(null, 204);
    }

    /**
     * Historial de ventas suspendidas ya resueltas (recuperadas o
     * descartadas) — a pedido, para poder exportar "todas las que fueron
     * vendidas o canceladas", no solo las que siguen pendientes. Mismo
     * patrón que SaleController::export().
     */
    public function export(Request $request)
    {
        $held = HeldSale::with('user:id,name')
            ->whereIn('status', ['recuperada', 'descartada'])
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('resolved_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('resolved_at', '<=', $d))
            ->orderBy('resolved_at')
            ->get();

        // Mismo patrón de resolución de nombres que index().
        $productIds = $held->pluck('items')->flatten(1)->pluck('product_id')->unique();
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

        $filename = 'ventas_suspendidas_'.now()->format('Y-m-d_His').'.csv';

        return response()->streamDownload(function () use ($held, $products) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Referencia', 'Nota', 'Productos', 'Piezas', 'Estado', 'Guardó', 'Creada', 'Resuelta']);
            foreach ($held as $hs) {
                $items = collect($hs->items);
                $piezas = $items->sum(fn ($i) => $i['quantity']);
                $productos = $items->map(function ($i) use ($products) {
                    $name = $products->get($i['product_id'])?->name ?? 'Producto ya no disponible';

                    return $i['quantity'].'x '.$name;
                })->implode(', ');

                fputcsv($out, [
                    $hs->reference_name,
                    $hs->note,
                    $productos,
                    $piezas,
                    $hs->status === 'recuperada' ? 'Recuperada (vendida)' : 'Descartada',
                    $hs->user->name ?? '—',
                    $hs->created_at->format('d/m/Y H:i'),
                    $hs->resolved_at?->format('d/m/Y H:i') ?? '—',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
