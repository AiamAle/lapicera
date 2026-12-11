<?php

namespace App\Support;

use App\Models\PushSubscription;
use App\Models\User;

/**
 * Fase 8: avisos push al personal del negocio, en la APP del negocio. Los
 * dueños (rol admin) reciben los avisos del negocio; a un empleado solo le
 * llegan los suyos (la cita que le apartaron, su recordatorio).
 */
class StaffNotifier
{
    /**
     * A los dueños activos del negocio y, además, a los trabajadores en
     * $alsoUserIds (sin repetir). Con $admins = false, solo a esos trabajadores.
     * Regresa a cuántos celulares llegó; nunca lanza excepción (ver WebPush::send).
     *
     * @param  array<int|null>  $alsoUserIds
     */
    public static function send(int $businessId, string $title, string $body, string $url, array $alsoUserIds = [], bool $admins = true): int
    {
        $alsoUserIds = array_values(array_filter($alsoUserIds));
        if (! $admins && ! $alsoUserIds) {
            return 0;
        }

        $userIds = User::withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('active', true)
            ->where(function ($query) use ($admins, $alsoUserIds) {
                $query->whereIn('id', $alsoUserIds);
                if ($admins) {
                    $query->orWhere('role', 'admin');
                }
            })
            ->pluck('id');

        $subscriptions = PushSubscription::withoutGlobalScope('business')->whereIn('user_id', $userIds)->get();

        return WebPush::send($subscriptions, $title, $body, $url);
    }
}
