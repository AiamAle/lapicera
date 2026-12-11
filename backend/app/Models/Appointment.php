<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cita de un cliente para un servicio. Estatus: pendiente · confirmada · atendida · cancelada. */
#[Fillable(['customer_id', 'service_id', 'user_id', 'starts_at', 'ends_at', 'status', 'notes', 'created_by', 'reminder_sent_at', 'staff_reminder_sent_at'])]
class Appointment extends Model
{
    use BelongsToBusiness;

    public const STATUSES = ['pendiente', 'confirmada', 'atendida', 'cancelada'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'staff_reminder_sent_at' => 'datetime',
        ];
    }

    /** Le avisa al cliente en su celular, si activó las notificaciones de la APP (fase 6). */
    public function notifyCustomer(string $message): int
    {
        return $this->customer->notifyPush($message);
    }

    /** "mañana a las 10:00", "hoy a las 17:30" o "el viernes 4 de diciembre a las 10:00". */
    public function whenText(): string
    {
        $start = $this->starts_at->copy()->locale('es');
        $day = match (true) {
            $start->isToday() => 'hoy',
            $start->isTomorrow() => 'mañana',
            default => 'el '.$start->isoFormat('dddd D [de] MMMM'),
        };

        return "{$day} a las {$start->format('H:i')}";
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** Empleado asignado. */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
