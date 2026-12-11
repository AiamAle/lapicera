<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Multi-tenant: con sesión iniciada, cada consulta del modelo se filtra
 * solo al negocio del usuario, y todo lo que se crea queda a nombre de ese
 * negocio. El negocio sale siempre del usuario autenticado, nunca del
 * request, así que ningún endpoint puede pedir datos de otro negocio. Sin
 * sesión (login, registro, seeders, consola) no filtra.
 *
 * hasUser() en vez de user(): no dispara la autenticación, así el propio
 * User puede usar este trait sin ciclarse mientras Sanctum lo resuelve.
 */
trait BelongsToBusiness
{
    protected static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope('business', function (Builder $query) {
            if (Auth::hasUser()) {
                $query->where($query->qualifyColumn('business_id'), Auth::user()->business_id);
            }
        });

        static::creating(function (Model $model) {
            if (Auth::hasUser()) {
                $model->business_id ??= Auth::user()->business_id;
            }
        });
    }
}
