<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/** Un negocio (tenant) de la plataforma. Todo lo demás cuelga de aquí vía business_id. */
#[Fillable(['name', 'logo_path', 'primary_color', 'address', 'phone', 'rfc', 'opening_hours', 'paid_until'])]
#[Hidden(['logo_path'])]
class Business extends Model
{
    protected $appends = ['logo_url'];

    protected function casts(): array
    {
        return [
            'opening_hours' => 'array',
            'paid_until' => 'date:Y-m-d',
            // Fase 8: el paid_until del que ya se avisó «por vencer» (un aviso por cada pago).
            'expiry_notified_for' => 'date:Y-m-d',
        ];
    }

    /** Al corriente con su mensualidad (fase 7): sin vencimiento, o pagado hasta hoy o después. */
    public function subscriptionActive(): bool
    {
        return $this->paid_until === null || $this->paid_until->gte(today());
    }

    /** Solo los negocios al corriente: los vencidos no salen en el catálogo de la APP del cliente. */
    public function scopeSubscribed(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('paid_until')->orWhereDate('paid_until', '>=', today()));
    }

    /** Suma meses pagados: desde donde iba si todavía no vence, o desde hoy si ya venció. */
    public function addPaidMonths(int $months): void
    {
        $from = $this->paid_until && $this->paid_until->gte(today()) ? $this->paid_until : today();
        $this->update(['paid_until' => $from->copy()->addMonthsNoOverflow($months)]);
    }

    /**
     * Ruta relativa, igual que Product::imageUrl(): el frontend le antepone
     * su API_URL. El ?v= cambia al subir otro logo, para que el navegador no
     * siga mostrando el anterior desde su caché.
     */
    protected function logoUrl(): Attribute
    {
        return Attribute::get(
            fn () => $this->logo_path ? "/businesses/{$this->id}/logo?v={$this->updated_at?->timestamp}" : null,
        );
    }

    /** Lo que cualquiera puede ver en el catálogo y en la APP del cliente: sin RFC ni fechas internas. */
    public function publicProfile(): array
    {
        return $this->only(['id', 'name', 'primary_color', 'logo_url', 'address', 'phone', 'opening_hours']);
    }
}
