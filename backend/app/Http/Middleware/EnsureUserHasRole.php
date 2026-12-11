<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe una ruta a uno o varios roles, ej: ->middleware('role:admin')
 * o ->middleware('role:admin,cajero').
 *
 * Con solo dos roles (admin/cajero) no hace falta un paquete de permisos
 * granular todavía — si más adelante se necesitan roles más finos (ej. un
 * "gerente" con acceso parcial), esto se puede migrar a spatie/laravel-permission
 * sin cambiar cómo se protegen las rutas.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->active || ! in_array($user->role, $roles, true)) {
            return response()->json([
                'message' => 'No tienes permiso para realizar esta acción.',
            ], 403);
        }

        return $next($request);
    }
}
