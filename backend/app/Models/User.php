<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['business_id', 'name', 'username', 'email', 'password', 'role', 'active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToBusiness, HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isCajero(): bool
    {
        return $this->role === 'cajero';
    }

    /**
     * Ventas realizadas por este usuario como cajero.
     */
    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    /** Celulares donde activó los avisos de la APP del negocio (fase 8). */
    public function pushSubscriptions()
    {
        return $this->hasMany(PushSubscription::class);
    }

    /**
     * Ventas que este usuario (admin) ha cancelado.
     */
    public function cancelledSales()
    {
        return $this->hasMany(Sale::class, 'cancelled_by');
    }

    /**
     * Movimientos de inventario generados por este usuario.
     */
    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }
}
