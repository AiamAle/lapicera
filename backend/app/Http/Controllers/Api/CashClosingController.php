<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashClosing;
use App\Models\CashOpening;
use App\Models\Membership;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CashClosingController extends Controller
{
    /**
     * Ventas del día (?date=YYYY-MM-DD, default hoy) desglosadas por método
     * de pago, más el fondo inicial de ese día si ya se registró (null si
     * no) — lo que alimenta la vista previa del formulario ANTES de
     * guardar el corte. Solo cuenta ventas completadas, igual que el resto
     * de los reportes.
     *
     * También manda `closing`: el corte YA guardado de ese día, si existe.
     * Solo hay UNA caja física en la tienda, así que si el admin ya cerró
     * el día, un cajero que entre después tiene que ver que ya se cerró —
     * antes esto no se checaba aquí y la pantalla se veía igual de
     * "abierta" para cualquiera que entrara, sin importar quién ya la
     * hubiera cerrado.
     */
    public function summary(Request $request)
    {
        $date = $request->query('date', now()->format('Y-m-d'));

        $rows = $this->paymentsByMethod($date);

        $openingAmount = CashOpening::where('date', $date)->value('opening_amount');
        $closing = CashClosing::where('date', $date)->with('creator:id,name')->first();

        return [
            'date' => $date,
            'opening_amount' => $openingAmount !== null ? (float) $openingAmount : null,
            'cash_sales' => (float) ($rows['efectivo'] ?? 0),
            'card_sales' => (float) ($rows['tarjeta'] ?? 0),
            'transfer_sales' => (float) ($rows['transferencia'] ?? 0),
            'closing' => $closing,
        ];
    }

    /**
     * Historial de cortes, más reciente primero. Un cajero solo ve los
     * cortes que él mismo registró; el admin ve todos — mismo criterio que
     * Avisos: un corte de caja es un registro de responsabilidad de quien
     * lo hizo, y el admin necesita ver todos para detectar diferencias.
     */
    public function index(Request $request)
    {
        return CashClosing::query()
            ->with('creator:id,name')
            ->when(! $request->user()->isAdmin(), fn ($q) => $q->where('created_by', $request->user()->id))
            ->orderByDesc('date')
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Registra el corte de caja. El desglose por método de pago SIEMPRE se
     * recalcula aquí desde las ventas reales de ese día — nunca se confía
     * en un total mandado por el frontend (mismo criterio que el descuento
     * de cliente frecuente o los totales de una venta). El fondo inicial
     * ya NO lo manda el frontend: se toma del `CashOpening` de ese día,
     * registrado una sola vez al entrar (ver CashOpeningController). Si
     * ese día no tiene fondo inicial registrado, no se puede cerrar.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'expenses' => ['sometimes', 'array'],
            'expenses.*.description' => ['required', 'string', 'max:255'],
            'expenses.*.amount' => ['required', 'numeric', 'min:0'],
            'final_count' => ['required', 'numeric', 'min:0'],
        ]);

        if (CashClosing::where('date', $data['date'])->exists()) {
            throw ValidationException::withMessages([
                'date' => 'Ese día ya se cerró — no se puede cerrar dos veces.',
            ]);
        }

        $opening = CashOpening::where('date', $data['date'])->first();
        if (! $opening) {
            throw ValidationException::withMessages([
                'date' => 'Ese día no tiene un fondo inicial registrado — hace falta indicarlo al iniciar sesión antes de poder cerrar la caja.',
            ]);
        }

        $rows = $this->paymentsByMethod($data['date']);

        $openingAmount = (float) $opening->opening_amount;
        $cashSales = (float) ($rows['efectivo'] ?? 0);
        $expenses = $data['expenses'] ?? [];
        $expensesTotal = round(collect($expenses)->sum('amount'), 2);
        $expectedCash = round($openingAmount + $cashSales - $expensesTotal, 2);

        $closing = CashClosing::create([
            'date' => $data['date'],
            'opening_amount' => $openingAmount,
            'cash_sales' => $cashSales,
            'card_sales' => (float) ($rows['tarjeta'] ?? 0),
            'transfer_sales' => (float) ($rows['transferencia'] ?? 0),
            'expenses' => $expenses,
            'expenses_total' => $expensesTotal,
            'expected_cash' => $expectedCash,
            'final_count' => $data['final_count'],
            'difference' => round($data['final_count'] - $expectedCash, 2),
            'created_by' => $request->user()->id,
        ]);

        return response()->json($closing->load('creator:id,name'), 201);
    }

    /**
     * CSV completo del corte de un día: fondo, ventas por método de pago,
     * gastos (uno por uno), efectivo esperado, conteo físico y diferencia
     * — seguido del detalle de ventas del día. A pedido: antes se
     * descargaba solo el detalle de ventas (mismo CSV que "Ventas"), sin
     * los datos del corte en sí ("que de todo lo que se pone al cerrar
     * caja, lo que sobra o falta, gastos y todo demas"). Los números del
     * corte salen del registro YA guardado — nunca se recalculan aquí —
     * para que el CSV coincida exactamente con lo que se cerró.
     */
    public function export(Request $request)
    {
        $date = $request->query('date', now()->format('Y-m-d'));
        $closing = CashClosing::where('date', $date)->with('creator:id,name')->first();

        $sales = Sale::query()
            ->with(['user:id,name', 'customer:id,name'])
            ->whereDate('created_at', $date)
            ->orderBy('created_at')
            ->get();

        $memberships = Membership::query()
            ->with(['customer:id,name', 'plan:id,name'])
            ->whereDate('created_at', $date)
            ->orderBy('created_at')
            ->get();

        $filename = 'corte-caja-'.$date.'.csv';

        return response()->streamDownload(function () use ($closing, $sales, $memberships, $date) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['Corte de caja', $date]);
            if ($closing) {
                fputcsv($out, ['Cerrado por', $closing->creator->name ?? '—', $closing->created_at->format('d/m/Y H:i')]);
                fputcsv($out, []);
                fputcsv($out, ['Fondo inicial', $closing->opening_amount]);
                fputcsv($out, ['Ventas en efectivo', $closing->cash_sales]);
                fputcsv($out, ['Ventas con tarjeta', $closing->card_sales]);
                fputcsv($out, ['Ventas por transferencia', $closing->transfer_sales]);
                fputcsv($out, []);
                fputcsv($out, ['Gastos / retiros']);
                foreach ($closing->expenses as $expense) {
                    fputcsv($out, [$expense['description'], $expense['amount']]);
                }
                fputcsv($out, ['Total gastos', $closing->expenses_total]);
                fputcsv($out, []);
                fputcsv($out, ['Efectivo esperado en caja', $closing->expected_cash]);
                fputcsv($out, ['Conteo físico final', $closing->final_count]);
                fputcsv($out, ['Diferencia (sobra/falta)', $closing->difference]);
            } else {
                fputcsv($out, ['Este día todavía no tiene un corte de caja guardado.']);
            }

            fputcsv($out, []);
            fputcsv($out, ['Detalle de ventas del día']);
            fputcsv($out, ['Folio', 'Fecha', 'Cajero', 'Cliente', 'Subtotal', 'Descuento', 'Total', 'Método de pago', 'Estado']);
            foreach ($sales as $sale) {
                fputcsv($out, [
                    $sale->folio,
                    $sale->created_at->format('d/m/Y H:i'),
                    $sale->user->name ?? '—',
                    $sale->customer->name ?? '—',
                    $sale->subtotal,
                    round((float) $sale->discount_total + (float) $sale->wholesale_discount_total, 2),
                    $sale->total,
                    $sale->payment_method,
                    $sale->status,
                ]);
            }

            // También entran a la caja (ver paymentsByMethod()), así que se
            // listan para que los totales de arriba cuadren con el detalle.
            if ($memberships->isNotEmpty()) {
                fputcsv($out, []);
                fputcsv($out, ['Membresías vendidas en el día']);
                fputcsv($out, ['Fecha', 'Cliente', 'Plan', 'Monto', 'Método de pago']);
                foreach ($memberships as $membership) {
                    fputcsv($out, [
                        $membership->created_at->format('d/m/Y H:i'),
                        $membership->customer->name ?? '—',
                        $membership->plan->name ?? '—',
                        $membership->price_paid,
                        $membership->payment_method,
                    ]);
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Lo cobrado en el día por método de pago: ventas completadas más
     * membresías vendidas, porque las dos entran a la misma caja. Sin las
     * membresías, el corte marcaría como «sobrante» cada plan cobrado.
     */
    private function paymentsByMethod(string $date): array
    {
        $sales = Sale::query()
            ->selectRaw('payment_method, SUM(total) as total')
            ->where('status', 'completada')
            ->whereDate('created_at', $date)
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method');

        $memberships = Membership::query()
            ->selectRaw('payment_method, SUM(price_paid) as total')
            ->whereDate('created_at', $date)
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method');

        $totals = [];
        foreach (['efectivo', 'tarjeta', 'transferencia'] as $method) {
            $totals[$method] = round((float) ($sales[$method] ?? 0) + (float) ($memberships[$method] ?? 0), 2);
        }

        return $totals;
    }
}
