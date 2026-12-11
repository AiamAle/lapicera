<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Servicio que ofrece un negocio (impresiones, engargolado, enmicado…), con precio y duración para agendarlo. */
#[Fillable(['name', 'price', 'duration_minutes', 'active'])]
class Service extends Model
{
    use BelongsToBusiness;

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'duration_minutes' => 'integer',
            'active' => 'boolean',
        ];
    }
}
