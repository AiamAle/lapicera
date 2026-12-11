<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Support\WebPush;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * Un celular o navegador donde se activaron los avisos: de un cliente en su
 * APP (fase 6, customer_id) o de un trabajador en la APP del negocio (fase 8, user_id).
 */
#[Fillable(['business_id', 'customer_id', 'user_id', 'endpoint', 'p256dh', 'auth'])]
class PushSubscription extends Model
{
    use BelongsToBusiness;

    /** Servicios de push de los navegadores: Chrome/Android, Firefox, Edge y Safari/iPhone. */
    public const SERVICES = ['fcm.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com', 'push.apple.com'];

    /** Lo que manda el navegador al activar los avisos (PushSubscription.toJSON()). */
    public const RULES = [
        'endpoint' => ['required', 'string', 'max:500'],
        'keys.p256dh' => ['required', 'string', 'max:100'],
        'keys.auth' => ['required', 'string', 'max:50'],
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Solo los celulares de clientes: las promociones no les llegan a los trabajadores. */
    public function scopeCustomers(Builder $query): void
    {
        $query->whereNotNull('customer_id');
    }

    /**
     * Guarda la suscripción que dio el navegador a nombre de un cliente o de un
     * trabajador. Si ese navegador ya era de otra cuenta, ahora es de esta.
     */
    public static function register(array $data, int $businessId, ?int $customerId = null, ?int $userId = null): void
    {
        $validKeys = strlen(WebPush::fromBase64url($data['keys']['p256dh'])) === 65
            && strlen(WebPush::fromBase64url($data['keys']['auth'])) === 16;
        if (! $validKeys || ! self::isPushService($data['endpoint'])) {
            throw ValidationException::withMessages(['endpoint' => 'Este navegador no es compatible con las notificaciones.']);
        }

        self::withoutGlobalScope('business')->updateOrCreate(
            ['endpoint' => $data['endpoint']],
            [
                'business_id' => $businessId,
                'customer_id' => $customerId,
                'user_id' => $userId,
                'p256dh' => $data['keys']['p256dh'],
                'auth' => $data['keys']['auth'],
            ],
        );
    }

    /** El servidor le hace POST a esta URL: solo se aceptan servicios de push reales, nunca una dirección cualquiera. */
    public static function isPushService(string $endpoint): bool
    {
        $host = (string) parse_url($endpoint, PHP_URL_HOST);

        return parse_url($endpoint, PHP_URL_SCHEME) === 'https'
            && collect(self::SERVICES)->contains(fn (string $domain) => $host === $domain || str_ends_with($host, ".{$domain}"));
    }
}
