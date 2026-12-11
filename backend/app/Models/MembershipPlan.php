<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Plan de membresía de un negocio (ej. «Plan Escolar»): precio, vigencia en días y descuento en sus compras. */
#[Fillable(['name', 'price', 'duration_days', 'discount_percent', 'active'])]
class MembershipPlan extends Model
{
    use BelongsToBusiness;

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'duration_days' => 'integer',
            'discount_percent' => 'decimal:2',
            'active' => 'boolean',
        ];
    }
}
