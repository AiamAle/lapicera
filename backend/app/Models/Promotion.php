<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Promoción que el negocio manda a sus clientes (fase 6): llega como notificación y se ve en el Inicio de la APP. */
#[Fillable(['title', 'body', 'sent_count', 'created_by'])]
class Promotion extends Model
{
    use BelongsToBusiness;
}
