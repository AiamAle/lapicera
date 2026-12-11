<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un pago de suscripción al administrador de Lapicera (fase 7): el ID con el
 * que se registra un negocio nuevo, o la renovación de uno que ya existe.
 */
#[Fillable(['code', 'months', 'amount', 'note', 'business_id', 'used_at', 'created_by'])]
class SubscriptionCode extends Model
{
    protected function casts(): array
    {
        return [
            'months' => 'integer',
            'amount' => 'decimal:2',
            'used_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Registra un pago de $months mensualidades con un ID nuevo, ej. "LAP-7K3Q-9XMD"
     * (sin 0/O ni 1/I, para dictarlo sin confusiones). Si es la renovación de
     * $business, queda usado por ese negocio desde ya.
     */
    public static function issue(int $months, ?string $note = null, ?int $createdBy = null, ?Business $business = null): self
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $block = fn () => collect(range(1, 4))->map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)])->join('');
        do {
            $code = "LAP-{$block()}-{$block()}";
        } while (static::where('code', $code)->exists());

        return static::create([
            'code' => $code,
            'months' => $months,
            'amount' => $months * config('services.platform.monthly_price'),
            'note' => $note,
            'business_id' => $business?->id,
            'used_at' => $business ? now() : null,
            'created_by' => $createdBy,
        ]);
    }
}
