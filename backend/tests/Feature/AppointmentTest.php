<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Fase 4: agendar dentro del horario, sin encimar citas del mismo empleado, y el estatus de atención. */
class AppointmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_agenda_con_horario_empleado_y_estatus(): void
    {
        $admin = User::create([
            'business_id' => 1, 'name' => 'Admin', 'username' => 'admin_a',
            'password' => 'secreto1', 'role' => 'admin', 'active' => true,
        ]);
        Sanctum::actingAs($admin);

        $hours = array_fill(0, 7, ['closed' => false, 'open' => '09:00', 'close' => '19:00']);
        $this->putJson('/api/business', ['name' => 'Lapicera', 'primary_color' => '#2563eb', 'opening_hours' => $hours])->assertOk();
        $service = $this->postJson('/api/services', ['name' => 'Engargolado', 'price' => 35, 'duration_minutes' => 30])->json();
        $customer = $this->postJson('/api/customers', ['name' => 'Ana'])->json();
        $day = today()->addDay()->toDateString();
        $at = fn (string $time) => ['customer_id' => $customer['id'], 'service_id' => $service['id'], 'starts_at' => "{$day} {$time}"];

        // Se agenda con empleado; dura lo que dura el servicio.
        $first = $this->postJson('/api/appointments', $at('10:00') + ['user_id' => $admin->id])
            ->assertCreated()->assertJsonPath('status', 'pendiente')->assertJsonPath('staff.name', 'Admin')->json();
        // La API manda las fechas en UTC (ISO-8601); en hora local termina a las 10:30.
        $this->assertSame('10:30', Carbon::parse($first['ends_at'])->setTimezone(config('app.timezone'))->format('H:i'));

        // El mismo empleado no puede tener otra cita encimada…
        $this->postJson('/api/appointments', $at('10:15') + ['user_id' => $admin->id])
            ->assertUnprocessable()->assertJsonValidationErrors('user_id');

        // …pero sí se puede agendar sin empleado y asignarlo después, si está libre.
        $second = $this->postJson('/api/appointments', $at('10:15'))->assertCreated()->json();
        $this->putJson("/api/appointments/{$second['id']}", ['user_id' => $admin->id])
            ->assertUnprocessable()->assertJsonValidationErrors('user_id');

        // Fuera del horario de atención, no.
        $this->postJson('/api/appointments', $at('18:45'))->assertUnprocessable()->assertJsonValidationErrors('starts_at');

        // Cancelar libera el horario del empleado.
        $this->putJson("/api/appointments/{$first['id']}", ['status' => 'cancelada'])->assertOk()->assertJsonPath('status', 'cancelada');
        $this->putJson("/api/appointments/{$second['id']}", ['user_id' => $admin->id, 'status' => 'confirmada'])
            ->assertOk()->assertJsonPath('status', 'confirmada');

        $this->getJson("/api/appointments?from={$day}&to={$day}")->assertOk()->assertJsonCount(2);
        $this->getJson('/api/staff')->assertOk()->assertJsonPath('0.name', 'Admin');

        // Otro negocio no ve ni toca esta agenda.
        Auth::forgetGuards();
        $this->postJson('/api/register', [
            'business_name' => 'Papelería B', 'name' => 'Dueña B',
            'username' => 'duena_b', 'password' => 'secreto2',
            'subscription_code' => $this->subscriptionCode(),
        ])->assertCreated();
        Sanctum::actingAs(User::where('username', 'duena_b')->firstOrFail());
        $this->getJson("/api/appointments?from={$day}&to={$day}")->assertOk()->assertJsonCount(0);
        $this->putJson("/api/appointments/{$second['id']}", ['status' => 'atendida'])->assertNotFound();
    }
}
