<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Fase 7: registrar un negocio con el ID que da el administrador, bloqueo al vencer y renovación. */
class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_id_de_suscripcion_vencimiento_y_renovacion(): void
    {
        $super = User::create([
            'business_id' => null, 'name' => 'Ale', 'username' => 'ale',
            'password' => 'secreto1', 'role' => 'superadmin', 'active' => true,
        ]);
        // Entra con usuario y contraseña como cualquiera; no tiene negocio.
        $this->postJson('/api/login', ['username' => 'ale', 'password' => 'secreto1'])->assertOk()
            ->assertJsonPath('user.role', 'superadmin')->assertJsonPath('user.business', null);

        $register = fn (?string $code, string $username = 'duena_b') => $this->postJson('/api/register', [
            'business_name' => 'Papelería B', 'name' => 'Dueña B', 'username' => $username,
            'password' => 'secreto2', 'subscription_code' => $code,
        ]);

        // Sin ID, o con uno que no existe, no se crea el negocio.
        $register(null)->assertUnprocessable()->assertJsonValidationErrors('subscription_code');
        $register('LAP-NOEX-ISTE')->assertUnprocessable()->assertJsonValidationErrors('subscription_code');
        $this->assertDatabaseMissing('businesses', ['name' => 'Papelería B']);

        // El administrador cobra y genera el ID ($500 por mes).
        Sanctum::actingAs($super);
        $code = $this->postJson('/api/platform/codes', ['months' => 1, 'note' => 'Papelería B, efectivo'])
            ->assertCreated()->assertJsonPath('amount', '500.00')->json('code');
        Auth::forgetGuards();

        // Con el ID válido (aunque lo escriba en minúsculas) se crea con un mes pagado; ese ID ya no sirve otra vez.
        $token = $register(strtolower($code))->assertCreated()->json('token');
        $business = Business::firstWhere('name', 'Papelería B');
        $this->assertSame(today()->addMonthNoOverflow()->toDateString(), $business->paid_until->toDateString());
        $register($code, 'otra_duena')->assertUnprocessable()->assertJsonValidationErrors('subscription_code');

        // Al corriente: trabaja normal.
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/products')->assertOk();

        // Venció: no puede hacer nada, se le dice que contacte al administrador; /me sí responde.
        Auth::forgetGuards();
        $this->travelTo(today()->addMonthNoOverflow()->addDay()->setTime(9, 0));
        $this->withToken($token)->getJson('/api/products')->assertStatus(402)
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'Contáctate con el administrador de Lapicera'));
        $this->withToken($token)->getJson('/api/me')->assertOk();
        // Su papelería tampoco sale para los clientes.
        $this->getJson('/api/businesses?'.http_build_query(['search' => 'Papelería B']))->assertOk()->assertJsonCount(0);
        $this->getJson("/api/businesses/{$business->id}")->assertNotFound();
        // Y un dueño de negocio no entra al panel del administrador.
        $this->withToken($token)->getJson('/api/platform/overview')->assertForbidden();

        // El administrador lo ve vencido y lo renueva: vuelve a funcionar, y el cobro queda en el historial.
        Auth::forgetGuards();
        Sanctum::actingAs($super);
        $overview = $this->getJson('/api/platform/overview')->assertOk();
        $row = collect($overview->json('businesses'))->firstWhere('name', 'Papelería B');
        $this->assertFalse($row['active']);
        $this->assertSame('duena_b', $row['owner']['username']);
        $this->postJson("/api/platform/businesses/{$business->id}/renew", ['months' => 1])->assertOk()
            ->assertJsonPath('income_this_month', fn ($income) => $income >= 500);
        $this->assertTrue($business->fresh()->subscriptionActive());
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/products')->assertOk();

        // Un ID sin usar se puede cancelar; uno usado, no.
        Auth::forgetGuards();
        Sanctum::actingAs($super);
        $unused = $this->postJson('/api/platform/codes', ['months' => 3])->assertCreated()->assertJsonPath('amount', '1500.00')->json('id');
        $usedId = collect($this->getJson('/api/platform/overview')->json('codes'))->firstWhere('code', $code)['id'];
        $this->deleteJson("/api/platform/codes/{$usedId}")->assertUnprocessable();
        $this->deleteJson("/api/platform/codes/{$unused}")->assertNoContent();
    }
}
