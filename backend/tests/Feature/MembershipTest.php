<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Fase 3: planes, asignación, renovación y que lo cobrado cuadre en el corte de caja. */
class MembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_asignar_renovar_y_cobrar_una_membresia(): void
    {
        $admin = User::create([
            'business_id' => 1, 'name' => 'Admin', 'username' => 'admin_a',
            'password' => 'secreto1', 'role' => 'admin', 'active' => true,
        ]);
        Sanctum::actingAs($admin);

        $customer = $this->postJson('/api/customers', ['name' => 'Ana'])->assertCreated()->json();
        $plan = $this->postJson('/api/membership-plans', [
            'name' => 'Plan Escolar', 'price' => 200, 'duration_days' => 30, 'discount_percent' => 10,
        ])->assertCreated()->json();
        $assign = ['customer_id' => $customer['id'], 'membership_plan_id' => $plan['id']];

        // Asignar: empieza hoy y dura 30 días contando hoy.
        $this->postJson('/api/memberships', $assign + ['payment_method' => 'efectivo'])
            ->assertCreated()
            ->assertJsonPath('starts_on', today()->toDateString())
            ->assertJsonPath('ends_on', today()->addDays(29)->toDateString())
            ->assertJsonPath('status', 'activa');

        // Renovar antes de que venza: el periodo nuevo empieza cuando termina el actual.
        $this->postJson('/api/memberships', $assign + ['payment_method' => 'tarjeta'])
            ->assertCreated()
            ->assertJsonPath('starts_on', today()->addDays(30)->toDateString())
            ->assertJsonPath('status', 'programada');

        // Un renglón por cliente: su periodo más reciente.
        $this->getJson('/api/memberships')->assertOk()->assertJsonCount(1)->assertJsonPath('0.status', 'programada');

        // El Punto de Venta ve la membresía vigente con su descuento.
        $this->getJson("/api/customers/{$customer['id']}/balance")
            ->assertOk()->assertJsonPath('membership.plan.discount_percent', '10.00');

        // Lo cobrado entra al corte de caja del día, cada cobro en su método de pago.
        $summary = $this->getJson('/api/cash-closings/summary')->assertOk();
        $this->assertEquals(200, $summary->json('cash_sales'));
        $this->assertEquals(200, $summary->json('card_sales'));

        // Otro negocio no puede usar ese plan ni ver esas membresías.
        Auth::forgetGuards();
        $this->postJson('/api/register', [
            'business_name' => 'Papelería B', 'name' => 'Dueña B',
            'username' => 'duena_b', 'password' => 'secreto2',
            'subscription_code' => $this->subscriptionCode(),
        ])->assertCreated();
        Sanctum::actingAs(User::where('username', 'duena_b')->firstOrFail());
        $customerB = $this->postJson('/api/customers', ['name' => 'Beto'])->assertCreated()->json();
        $this->postJson('/api/memberships', [
            'customer_id' => $customerB['id'], 'membership_plan_id' => $plan['id'], 'payment_method' => 'efectivo',
        ])->assertUnprocessable()->assertJsonValidationErrors('membership_plan_id');
        $this->getJson('/api/memberships')->assertOk()->assertJsonCount(0);
    }
}
