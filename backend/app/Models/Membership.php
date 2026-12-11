<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un periodo de membresía de un cliente. Renovar crea otro periodo, no alarga este. */
#[Fillable([
    'customer_id', 'membership_plan_id', 'starts_on', 'ends_on', 'price_paid', 'payment_method', 'created_by',
])]
class Membership extends Model
{
    use BelongsToBusiness;

    /** Días antes del vencimiento en que ya se marca «por vencer». */
    private const EXPIRING_DAYS = 7;

    protected $appends = ['status', 'days_left'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'price_paid' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class, 'membership_plan_id');
    }

    /** Días que le quedan contando hoy (0 si ya venció). */
    protected function daysLeft(): Attribute
    {
        return Attribute::get(fn () => max(0, (int) today()->diffInDays($this->ends_on, false) + 1));
    }

    /** programada (aún no empieza) · activa · por_vencer · vencida */
    protected function status(): Attribute
    {
        return Attribute::get(function () {
            if ($this->starts_on->gt(today())) {
                return 'programada';
            }
            if ($this->ends_on->lt(today())) {
                return 'vencida';
            }

            return $this->days_left <= self::EXPIRING_DAYS ? 'por_vencer' : 'activa';
        });
    }
}
