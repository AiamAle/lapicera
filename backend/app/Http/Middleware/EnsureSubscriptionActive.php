<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fase 7: si la mensualidad del negocio ya venció, ni el negocio ni la APP de
 * sus clientes pueden hacer nada hasta que el administrador de Lapicera la
 * renueve. 402 ("falta el pago"): las apps lo detectan y muestran el aviso.
 */
class EnsureSubscriptionActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $business = $request->user()?->business;

        if ($business && ! $business->subscriptionActive()) {
            return response()->json([
                'message' => $request->user() instanceof Customer
                    ? 'Esta papelería no está disponible por ahora.'
                    : "Tu suscripción venció el {$business->paid_until->format('d/m/Y')}. Contáctate con el administrador de Lapicera para renovarla.",
            ], 402);
        }

        return $next($request);
    }
}
