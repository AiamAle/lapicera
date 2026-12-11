<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'date', 'opening_amount', 'cash_sales', 'card_sales', 'transfer_sales',
    'expenses', 'expenses_total', 'expected_cash', 'final_count', 'difference', 'created_by',
])]
class CashClosing extends Model
{
    use BelongsToBusiness;

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'opening_amount' => 'decimal:2',
            'cash_sales' => 'decimal:2',
            'card_sales' => 'decimal:2',
            'transfer_sales' => 'decimal:2',
            'expenses' => 'array',
            'expenses_total' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'final_count' => 'decimal:2',
            'difference' => 'decimal:2',
        ];
    }

    /**
     * Quién registró el corte (cajero o admin).
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
