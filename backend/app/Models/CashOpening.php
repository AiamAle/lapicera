<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['date', 'opening_amount', 'created_by'])]
class CashOpening extends Model
{
    use BelongsToBusiness;

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'opening_amount' => 'decimal:2',
        ];
    }

    /**
     * Quién registró el fondo inicial del día (cajero o admin, el primero
     * que haya entrado).
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
