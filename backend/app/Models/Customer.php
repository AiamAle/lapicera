<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Support\WebPush;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

/**
 * Cliente frecuente del negocio. Desde la fase 5 también entra a la APP del
 * cliente (por eso es Authenticatable y tiene tokens de Sanctum, igual que
 * User), pero solo si tiene contraseña.
 */
#[Fillable(['customer_number', 'name', 'phone', 'email', 'password', 'enrolled_at', 'active'])]
#[Hidden(['password', 'remember_token'])]
class Customer extends Authenticatable
{
    use BelongsToBusiness, HasApiTokens;

    protected function casts(): array
    {
        return [
            'enrolled_at' => 'date',
            'active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** Celulares o navegadores donde activó las notificaciones de la APP (fase 6). */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /** Ya puede entrar a la APP del cliente. */
    protected function hasApp(): Attribute
    {
        return Attribute::get(fn () => $this->password !== null);
    }

    /**
     * Da de alta al cliente con su número "CLI-0001", que se arma con el id
     * (igual que el folio de las ventas). En una transacción para que dos
     * altas al mismo tiempo no choquen con el "TEMP" del índice único.
     */
    public static function enroll(array $attributes): self
    {
        return DB::transaction(function () use ($attributes) {
            $customer = static::forceCreate($attributes + ['customer_number' => 'TEMP', 'enrolled_at' => today()]);
            $customer->update(['customer_number' => 'CLI-'.str_pad((string) $customer->id, 4, '0', STR_PAD_LEFT)]);

            return $customer;
        });
    }

    /**
     * Los clientes del negocio con ese correo o ese teléfono. El teléfono se
     * compara solo por sus dígitos: en el mostrador cada quien lo escribe
     * distinto ("492 107 1853" es el mismo que "4921071853").
     */
    public static function withLogin(int $businessId, string $login): Collection
    {
        $query = static::withoutGlobalScope('business')->where('business_id', $businessId);

        if (str_contains($login, '@')) {
            return $query->where('email', mb_strtolower(trim($login)))->get();
        }

        $digits = preg_replace('/\D/', '', $login);

        // shortcut: compara en PHP los teléfonos de todo el negocio; si un negocio llega a miles de clientes, guardar el teléfono ya normalizado en su propia columna.
        return $query->whereNotNull('phone')->get()
            ->filter(fn (self $customer) => $digits !== '' && preg_replace('/\D/', '', $customer->phone) === $digits)
            ->values();
    }

    /** La membresía vigente hoy, con su plan; null si no tiene o ya venció. */
    public function activeMembership(): ?Membership
    {
        return $this->memberships()
            ->with('plan')
            ->whereDate('starts_on', '<=', today())
            ->whereDate('ends_on', '>=', today())
            ->latest('ends_on')
            ->first();
    }

    /**
     * Cuánto % de cada compra gana hoy como saldo: la mitad del descuento de
     * su membresía vigente (plan del 10% → 5%). Sin membresía no gana.
     */
    public function earnPercent(): float
    {
        return round((float) ($this->activeMembership()?->plan?->discount_percent ?? 0) / 2, 2);
    }

    /**
     * Saldo de cliente frecuente, calculado siempre al vuelo desde el
     * historial de ventas (nunca se guarda un contador aparte): cada venta
     * guarda en loyalty_earned lo que ganó al cobrarse, y discount_total lo
     * que se usó de saldo. Así una venta cancelada "regresa" las dos cosas
     * sin código extra.
     */
    /** Le avisa en su celular, si activó las notificaciones de la APP (fase 6); el título es el nombre del negocio. */
    public function notifyPush(string $message, string $url = '/inicio'): int
    {
        return WebPush::send($this->pushSubscriptions, $this->business->name, $message, $url);
    }

    public function loyaltyBalance(): array
    {
        $completed = fn () => $this->sales()->where('status', 'completada');
        $earned = (float) $completed()->sum('loyalty_earned');
        $redeemed = (float) $completed()->sum('discount_total');

        return [
            'accrued_total' => round($earned, 2),
            'redeemed_total' => round($redeemed, 2),
            'available' => max(round($earned - $redeemed, 2), 0.0),
            'earn_percent' => $this->earnPercent(),
        ];
    }
}
