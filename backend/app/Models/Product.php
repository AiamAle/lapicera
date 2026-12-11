<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'category_id', 'supplier_id', 'name', 'barcode', 'sku',
    'purchase_price', 'sale_price', 'tax_rate', 'stock', 'min_stock', 'image_path', 'active',
])]
class Product extends Model
{
    use BelongsToBusiness;

    /** Se manda siempre calculada junto con el modelo — ver ProductController::showPhoto(). */
    protected $appends = ['image_url'];

    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'tax_rate' => 'decimal:4',
            'stock' => 'integer',
            'min_stock' => 'integer',
            'active' => 'boolean',
        ];
    }

    /**
     * Ruta relativa (NO absoluta) a la foto — el frontend le antepone su
     * propio API_URL. A propósito no se arma la URL completa aquí con
     * Storage::url()/APP_URL: eso depende de que "php artisan storage:link"
     * se haya corrido bien, y en Windows falla sin permisos de admin.
     * ProductController::showPhoto() sirve el archivo directo, sin symlink.
     * Null si el producto no tiene foto.
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(
            fn () => $this->image_path ? "/products/{$this->id}/photo" : null,
        );
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Estado de inventario, tal como se muestra en las pantallas de
     * Inventario / Alertas: 'agotado' | 'bajo' | 'suficiente'.
     */
    public function stockStatus(): string
    {
        if ($this->stock <= 0) {
            return 'agotado';
        }

        if ($this->stock <= $this->min_stock) {
            return 'bajo';
        }

        return 'suficiente';
    }
}
