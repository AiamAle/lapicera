<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'department'])]
class Category extends Model
{
    use BelongsToBusiness;

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
