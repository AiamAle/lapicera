<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * El personal y los clientes de la APP usan el mismo Sanctum, así que el
 * token solo no dice de quién es. Esto separa las rutas:
 * ->middleware('account:staff') deja pasar solo a trabajadores (User) y
 * ->middleware('account:customer') solo a clientes (Customer). Sin esto, un
 * cliente con su token podría pedir /customers o /sales de su papelería.
 */
class EnsureAccountType
{
    public function handle(Request $request, Closure $next, string $type): Response
    {
        $model = $type === 'customer' ? Customer::class : User::class;

        if (! $request->user() instanceof $model) {
            return response()->json([
                'message' => 'No tienes permiso para realizar esta acción.',
            ], 403);
        }

        return $next($request);
    }
}
