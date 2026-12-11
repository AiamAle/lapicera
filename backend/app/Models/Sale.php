<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'folio', 'user_id', 'customer_id', 'subtotal', 'tax_total', 'discount_total',
    'wholesale_discount_total', 'total', 'loyalty_earned',
    'payment_method', 'amount_received', 'change_given', 'status',
    'cancelled_at', 'cancelled_by', 'cancel_reason',
])]
class Sale extends Model
{
    use BelongsToBusiness;

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'wholesale_discount_total' => 'decimal:2',
            'total' => 'decimal:2',
            'loyalty_earned' => 'decimal:2',
            'amount_received' => 'decimal:2',
            'change_given' => 'decimal:2',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Cajero que realizó la venta.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Administrador que canceló la venta (si aplica).
     */
    public function cancelledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * Cliente frecuente asociado (opcional — una venta de mostrador puede
     * no tener cliente).
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
