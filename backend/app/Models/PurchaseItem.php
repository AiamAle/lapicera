<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'purchase_id', 'product_id', 'product_name', 'tax_rate', 'quantity', 'unit_cost', 'subtotal',
    // Campos del "Conceptos" de una factura CFDI (ver migración) — capturados
    // tal cual los pide el dueño, no se usan en ningún cálculo más allá de
    // discount/tax_amount abajo.
    'clave_sat', 'identificacion', 'clave_unidad', 'unidad', 'discount', 'is_tax_object', 'tax_amount',
])]
class PurchaseItem extends Model
{
    protected function casts(): array
    {
        return [
            'tax_rate' => 'decimal:4',
            'quantity' => 'integer',
            'unit_cost' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'is_tax_object' => 'boolean',
            'tax_amount' => 'decimal:2',
        ];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
