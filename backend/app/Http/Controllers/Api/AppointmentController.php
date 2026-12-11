<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Business;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

/** Agenda del negocio: cajero y admin ven, agendan, asignan empleado y cambian el estatus de atención. */
class AppointmentController extends Controller
{
    private const WITH = ['customer:id,name,customer_number', 'service:id,name,duration_minutes', 'staff:id,name'];

    /** Citas de un rango de días (?from=&to=, por default hoy), en orden de hora. */
    public function index(Request $request)
    {
        $from = $request->query('from', today()->toDateString());
        $to = $request->query('to', $from);

        return Appointment::with(self::WITH)
            ->whereDate('starts_at', '>=', $from)
            ->whereDate('starts_at', '<=', $to)
            ->orderBy('starts_at')
            ->get();
    }

    public function store(Request $request)
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('business_id', $businessId)],
            'service_id' => [
                'required', 'integer',
                Rule::exists('services', 'id')->where('business_id', $businessId)->where('active', true),
            ],
            'user_id' => ['nullable', 'integer', $this->staffRule($businessId)],
            'starts_at' => ['required', 'date', 'after:now'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'starts_at.after' => 'Esa fecha y hora ya pasó.',
        ]);

        // La duración la pone el servicio, no el request.
        $service = Service::findOrFail($data['service_id']);
        $start = Carbon::parse($data['starts_at']);
        $end = $start->copy()->addMinutes($service->duration_minutes);

        $this->ensureWithinHours($request->user()->business, $start, $end);
        $this->ensureStaffFree($data['user_id'] ?? null, $start, $end);

        $appointment = Appointment::create([
            'customer_id' => $data['customer_id'],
            'service_id' => $service->id,
            'user_id' => $data['user_id'] ?? null,
            'starts_at' => $start,
            'ends_at' => $end,
            'status' => 'pendiente',
            'notes' => $data['notes'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        return response()->json($appointment->load(self::WITH), 201);
    }

    /** Asignar (o quitar) al empleado y cambiar el estatus de atención. */
    public function update(Request $request, Appointment $appointment)
    {
        $data = $request->validate([
            'user_id' => ['sometimes', 'nullable', 'integer', $this->staffRule($request->user()->business_id)],
            'status' => ['sometimes', Rule::in(Appointment::STATUSES)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        // Se revisan choques si cambia el empleado o si se reactiva una cita cancelada.
        $userId = array_key_exists('user_id', $data) ? $data['user_id'] : $appointment->user_id;
        $status = $data['status'] ?? $appointment->status;
        if ($status !== 'cancelada' && ($userId != $appointment->user_id || $appointment->status === 'cancelada')) {
            $this->ensureStaffFree($userId, $appointment->starts_at, $appointment->ends_at, $appointment->id);
        }

        $appointment->update($data);

        // Fase 6: el cliente se entera en su celular cuando le confirman o le cancelan la cita.
        if ($appointment->wasChanged('status') && in_array($appointment->status, ['confirmada', 'cancelada'], true)) {
            $service = $appointment->service->name;
            $appointment->notifyCustomer($appointment->status === 'confirmada'
                ? "Confirmada: tu cita de {$service} es {$appointment->whenText()}."
                : "Se canceló tu cita de {$service} ({$appointment->whenText()}). Puedes apartar otro horario en la APP.");
        }

        return $appointment->load(self::WITH);
    }

    /** Un empleado activo del mismo negocio. */
    private function staffRule(int $businessId): Exists
    {
        return Rule::exists('users', 'id')->where('business_id', $businessId)->where('active', true);
    }

    /** Dentro del horario de «Mi negocio»; si el negocio no lo ha configurado, no se limita. */
    private function ensureWithinHours(Business $business, Carbon $start, Carbon $end): void
    {
        $day = $business->opening_hours[$start->dayOfWeekIso - 1] ?? null;
        if (! $day) {
            return;
        }

        // "HH:MM" en 24 h se compara bien como texto.
        if ($day['closed'] || ! $start->isSameDay($end)
            || $start->format('H:i') < $day['open'] || $end->format('H:i') > $day['close']) {
            throw ValidationException::withMessages([
                'starts_at' => 'Ese horario está fuera del horario de atención del negocio.',
            ]);
        }
    }

    /** Un empleado no puede tener dos citas encimadas; las canceladas ya no ocupan su horario. */
    private function ensureStaffFree(?int $userId, Carbon $start, Carbon $end, ?int $ignoreId = null): void
    {
        if (! $userId) {
            return;
        }

        $busy = Appointment::where('user_id', $userId)
            ->where('status', '!=', 'cancelada')
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->exists();

        if ($busy) {
            throw ValidationException::withMessages([
                'user_id' => 'Esa persona ya tiene otra cita en ese horario.',
            ]);
        }
    }
}
