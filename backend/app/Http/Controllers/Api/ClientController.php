<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\MembershipPlan;
use App\Models\Promotion;
use App\Models\PushSubscription;
use App\Models\Service;
use App\Models\User;
use App\Support\StaffNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * La APP del cliente ya con sesión: agendar (requerimiento B2, CU-07) y
 * consultar su membresía (B3, CU-08). Todo sale del cliente autenticado:
 * solo ve lo suyo, y BelongsToBusiness filtra a su negocio.
 */
class ClientController extends Controller
{
    /** Cada cuánto se ofrece un horario: 9:00, 9:30, 10:00… */
    private const SLOT_MINUTES = 30;

    private const WITH = ['service:id,name,price,duration_minutes', 'staff:id,name'];

    /** Horarios libres ("HH:MM") de un día para un servicio y, si eligió a alguien, para esa persona. */
    public function slots(Request $request)
    {
        return response()->json($this->freeSlots($request->user(), $this->validated($request)));
    }

    /** Sus citas de hoy en adelante, en orden de hora; también las canceladas, para que se entere. */
    public function appointments(Request $request)
    {
        return $request->user()->appointments()
            ->with(self::WITH)
            ->where('starts_at', '>=', today())
            ->orderBy('starts_at')
            ->get();
    }

    /** Apartar una cita: queda «pendiente» hasta que el negocio la confirme en su agenda (CU-04). */
    public function book(Request $request)
    {
        $customer = $request->user();
        $data = $this->validated($request, [
            'time' => ['required', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        // En una transacción: en SQLite, si dos clientes apartan el mismo horario al mismo tiempo, solo una cita se guarda.
        $appointment = DB::transaction(function () use ($customer, $data) {
            if (! in_array($data['time'], $this->freeSlots($customer, $data), true)) {
                throw ValidationException::withMessages([
                    'time' => 'Ese horario ya no está disponible. Elige otro.',
                ]);
            }

            $service = Service::findOrFail($data['service_id']);
            $start = Carbon::parse("{$data['date']} {$data['time']}");

            return $customer->appointments()->create([
                'service_id' => $service->id,
                'user_id' => $data['user_id'] ?? null,
                'starts_at' => $start,
                'ends_at' => $start->copy()->addMinutes($service->duration_minutes),
                'status' => 'pendiente',
                'notes' => $data['notes'] ?? null,
            ]);
        });
        $appointment->load(self::WITH);

        // Fase 8: le avisa al dueño y, si el cliente eligió quién lo atiende, a esa persona.
        $who = $appointment->staff ? " · atiende {$appointment->staff->name}" : '';
        StaffNotifier::send(
            $customer->business_id,
            'Nueva cita',
            "{$customer->name} · {$appointment->service->name} · {$appointment->whenText()}{$who}",
            '/agenda',
            [$appointment->user_id],
        );

        return response()->json($appointment, 201);
    }

    /**
     * «Mi membresía»: el periodo actual (o el último que tuvo), el siguiente si
     * ya renovó, los planes del negocio, su saldo de cliente frecuente, lo que
     * lleva ahorrado y su historial de visitas (compras y citas atendidas).
     */
    public function membership(Request $request)
    {
        $customer = $request->user();
        $memberships = $customer->memberships()->with('plan:id,name,discount_percent')->orderBy('starts_on')->get();
        $sales = fn () => $customer->sales()->where('status', 'completada');
        $attended = fn () => $customer->appointments()->where('status', 'atendida');

        $visits = $sales()->latest()->limit(20)->get(['folio', 'total', 'created_at'])
            ->map(fn ($sale) => ['type' => 'compra', 'at' => $sale->created_at, 'title' => $sale->folio, 'total' => $sale->total])
            ->concat($attended()->with('service:id,name')->latest('starts_at')->limit(20)->get()
                ->map(fn ($appointment) => ['type' => 'cita', 'at' => $appointment->starts_at, 'title' => $appointment->service?->name, 'total' => null]))
            ->sortByDesc('at')
            ->take(20)
            ->values();

        return response()->json([
            'current' => $memberships->where('status', '!=', 'programada')->last(),
            'next' => $memberships->firstWhere('status', 'programada'),
            'plans' => MembershipPlan::where('active', true)->orderBy('price')->get(['id', 'name', 'price', 'duration_days', 'discount_percent']),
            'loyalty' => $customer->loyaltyBalance(),
            'savings_total' => round((float) $sales()->sum('discount_total') + (float) $sales()->sum('wholesale_discount_total'), 2),
            'visits_count' => $sales()->count() + $attended()->count(),
            'visits' => $visits,
        ]);
    }

    /**
     * Activar las notificaciones en este celular (fase 6): guarda la suscripción
     * que dio el navegador. Si el mismo navegador ya era de otra cuenta, ahora
     * es de esta.
     */
    public function subscribe(Request $request)
    {
        $customer = $request->user();
        PushSubscription::register($request->validate(PushSubscription::RULES), $customer->business_id, customerId: $customer->id);

        return response()->json(['message' => 'Notificaciones activadas.'], 201);
    }

    /** Promociones del último mes: se ven en Inicio aunque no haya activado las notificaciones (CU-09). */
    public function promotions()
    {
        return Promotion::where('created_at', '>=', now()->subMonth())
            ->latest()
            ->limit(5)
            ->get(['id', 'title', 'body', 'created_at']);
    }

    /** Servicio activo y persona activa del mismo negocio, y el día (con lo que haga falta para apartar). */
    private function validated(Request $request, array $extra = []): array
    {
        $businessId = $request->user()->business_id;

        return $request->validate([
            'service_id' => [
                'required', 'integer',
                Rule::exists('services', 'id')->where('business_id', $businessId)->where('active', true),
            ],
            'user_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('business_id', $businessId)->where('active', true),
            ],
            'date' => ['required', 'date_format:Y-m-d'],
            ...$extra,
        ]);
    }

    /**
     * Misma regla que la agenda del negocio (CU-04): dentro del horario de
     * atención, en el futuro y sin encimarse con otra cita de la misma
     * persona; las canceladas ya no ocupan. Además, las citas sin asignar
     * también van a ocupar a alguien: las personas libres a esa hora tienen
     * que ser más que esas citas, y si eligió a alguien, esa persona libre.
     */
    private function freeSlots(Customer $customer, array $data): array
    {
        $day = Carbon::parse($data['date']);
        $hours = $customer->business->opening_hours[$day->dayOfWeekIso - 1] ?? null;
        if (! $hours || $hours['closed']) {
            return [];
        }

        $duration = Service::findOrFail($data['service_id'])->duration_minutes;
        $open = $day->copy()->setTimeFromTimeString($hours['open']);
        $close = $day->copy()->setTimeFromTimeString($hours['close']);
        $userId = $data['user_id'] ?? null;
        $staff = User::where('active', true)->pluck('id');
        $taken = Appointment::where('status', '!=', 'cancelada')
            ->where('starts_at', '<', $close)
            ->where('ends_at', '>', $open)
            ->get(['user_id', 'starts_at', 'ends_at']);

        $slots = [];
        for ($start = $open; $start->copy()->addMinutes($duration)->lte($close); $start = $start->copy()->addMinutes(self::SLOT_MINUTES)) {
            $end = $start->copy()->addMinutes($duration);
            $overlapping = $taken->filter(fn (Appointment $a) => $a->starts_at->lt($end) && $a->ends_at->gt($start));
            $free = $staff->diff($overlapping->pluck('user_id'));

            if ($start->isFuture() && $free->count() > $overlapping->whereNull('user_id')->count()
                && (! $userId || $free->contains($userId))) {
                $slots[] = $start->format('H:i');
            }
        }

        return $slots;
    }
}
