<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\SubscriptionCode;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Panel del administrador de Lapicera (fase 7, rol superadmin, sin negocio):
 * los tenderos le pagan su mensualidad; él genera el ID con el que registran
 * su negocio, y renueva los que ya existen. Lo ve todo, sin el filtro por negocio.
 */
class PlatformController extends Controller
{
    /** Negocios con su vencimiento, los últimos IDs/pagos y lo cobrado este mes. */
    public function overview()
    {
        // El dueño de cada negocio: su primer admin. Sin el filtro por negocio (el superadmin no tiene uno).
        $owners = User::withoutGlobalScope('business')
            ->where('role', 'admin')
            ->orderBy('id')
            ->get(['business_id', 'name', 'username'])
            ->unique('business_id')
            ->keyBy('business_id');

        return response()->json([
            'monthly_price' => (float) config('services.platform.monthly_price'),
            'income_this_month' => (float) SubscriptionCode::where('created_at', '>=', now()->startOfMonth())->sum('amount'),
            'businesses' => Business::orderBy('name')->get()->map(fn (Business $business) => [
                'id' => $business->id,
                'name' => $business->name,
                'created_at' => $business->created_at,
                'paid_until' => $business->paid_until?->toDateString(),
                'active' => $business->subscriptionActive(),
                'owner' => $owners->get($business->id)?->only(['name', 'username']),
            ]),
            'codes' => SubscriptionCode::with('business:id,name')->latest()->limit(50)->get(),
        ]);
    }

    /** Un tendero pagó: genera el ID que escribe en «¿Negocio nuevo?» para registrar su negocio. */
    public function issue(Request $request)
    {
        $data = $request->validate([
            'months' => ['required', 'integer', 'min:1', 'max:12'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(SubscriptionCode::issue($data['months'], $data['note'] ?? null, $request->user()->id), 201);
    }

    /** El negocio volvió a pagar: más meses, y queda como un pago más en el historial. */
    public function renew(Request $request, Business $business)
    {
        $data = $request->validate(['months' => ['required', 'integer', 'min:1', 'max:12']]);

        DB::transaction(function () use ($business, $data, $request) {
            SubscriptionCode::issue($data['months'], 'Renovación', $request->user()->id, $business);
            $business->addPaidMonths($data['months']);
        });

        return $this->overview();
    }

    /** Un ID que nadie ha usado se puede cancelar (por ejemplo, si se generó por error). */
    public function cancel(SubscriptionCode $subscriptionCode)
    {
        if ($subscriptionCode->used_at) {
            throw ValidationException::withMessages(['code' => 'Ese ID ya se usó; no se puede cancelar.']);
        }

        $subscriptionCode->delete();

        return response()->json(null, 204);
    }
}
