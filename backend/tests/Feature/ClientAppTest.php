<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Fase 5: la APP del cliente — catálogo, su cuenta, horarios libres, apartar cita y «Mi membresía». */
class ClientAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_cliente_entra_a_su_papeleria_aparta_cita_y_ve_su_membresia(): void
    {
        $admin = User::create([
            'business_id' => 1, 'name' => 'Admin', 'username' => 'admin_a',
            'password' => 'secreto1', 'role' => 'admin', 'active' => true,
        ]);
        Sanctum::actingAs($admin);

        $hours = array_fill(0, 7, ['closed' => false, 'open' => '09:00', 'close' => '19:00']);
        $this->putJson('/api/business', ['name' => 'Lapicera', 'primary_color' => '#2563eb', 'opening_hours' => $hours])->assertOk();
        $service = $this->postJson('/api/services', ['name' => 'Engargolado', 'price' => 35, 'duration_minutes' => 30])->json();
        $ana = $this->postJson('/api/customers', ['name' => 'Ana', 'phone' => '492 107 1853'])
            ->assertCreated()->assertJsonPath('has_app', false)->json();
        $plan = $this->postJson('/api/membership-plans', [
            'name' => 'Plan Escolar', 'price' => 200, 'duration_days' => 30, 'discount_percent' => 10,
        ])->json();
        $this->postJson('/api/memberships', [
            'customer_id' => $ana['id'], 'membership_plan_id' => $plan['id'], 'payment_method' => 'efectivo',
        ])->assertCreated();
        Auth::forgetGuards();

        // Catálogo público: lo que la papelería muestra, sin su RFC.
        $this->getJson('/api/businesses?search=Lapi')->assertOk()
            ->assertJsonPath('0.name', 'Lapicera')->assertJsonMissingPath('0.rfc');
        $this->getJson('/api/businesses/1')->assertOk()->assertJsonPath('primary_color', '#2563eb');

        // Con el teléfono de una clienta del mostrador nadie se adueña de su cuenta…
        $this->postJson('/api/client/register', [
            'business_id' => 1, 'name' => 'Otra', 'phone' => '4921071853', 'password' => 'secreto9',
        ])->assertUnprocessable()->assertJsonValidationErrors('phone');

        // …hasta que el negocio le pone contraseña en «Clientes».
        Sanctum::actingAs($admin);
        $this->putJson("/api/customers/{$ana['id']}", ['password' => 'anita123'])->assertOk()->assertJsonPath('has_app', true);
        Auth::forgetGuards();

        // Entra con su teléfono escrito como sea.
        $this->postJson('/api/client/login', ['business_id' => 1, 'login' => '492-107-18-53', 'password' => 'otra'])
            ->assertUnprocessable()->assertJsonValidationErrors('login');
        $token = $this->postJson('/api/client/login', ['business_id' => 1, 'login' => '(492) 107 1853', 'password' => 'anita123'])
            ->assertOk()->assertJsonPath('customer.business.name', 'Lapicera')->json('token');

        // Un cliente nuevo sí se registra solo.
        $beto = $this->postJson('/api/client/register', [
            'business_id' => 1, 'name' => 'Beto', 'phone' => '492 555 0000', 'email' => 'Beto@Mail.com', 'password' => 'betito1',
        ])->assertCreated()->assertJsonPath('customer.email', 'beto@mail.com')->json('token');

        // El token del cliente no abre nada del personal, ni el del personal la APP.
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/customers')->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($admin->createToken('pos')->plainTextToken)->getJson('/api/client/me')->assertForbidden();
        Auth::forgetGuards();

        $client = fn () => $this->withToken($token);
        $day = today()->addDay()->toDateString();
        $slots = fn (array $query = []) => $client()
            ->getJson('/api/client/slots?'.http_build_query(['service_id' => $service['id'], 'date' => $day] + $query))
            ->assertOk()->json();
        $book = fn (string $time, array $extra = []) => $client()->postJson('/api/client/appointments', [
            'service_id' => $service['id'], 'date' => $day, 'time' => $time,
        ] + $extra);

        // De 9:00 a 19:00 cada media hora, con un servicio de 30 min: la última a las 18:30.
        $this->assertSame(['09:00', '18:30'], [$slots()[0], $slots()[19]]);
        $this->assertCount(20, $slots());

        // Aparta con «Cualquiera»: queda pendiente y sin quién la agendó en mostrador.
        $id = $book('10:00')->assertCreated()
            ->assertJsonPath('status', 'pendiente')->assertJsonPath('created_by', null)
            ->assertJsonPath('service.name', 'Engargolado')->json('id');

        // Con una sola persona en el negocio ese horario ya no se ofrece ni se aparta otra vez.
        $this->assertNotContains('10:00', $slots());
        $this->assertNotContains('10:00', $slots(['user_id' => $admin->id]));
        $book('10:00')->assertUnprocessable()->assertJsonValidationErrors('time');
        $book('19:00')->assertUnprocessable()->assertJsonValidationErrors('time');
        $client()->getJson('/api/client/slots?'.http_build_query([
            'service_id' => $service['id'], 'date' => today()->subDay()->toDateString(),
        ]))->assertOk()->assertExactJson([]);

        // Con una segunda persona vuelve a haber lugar; si se elige a alguien, tiene que estar libre.
        $lucia = User::create([
            'business_id' => 1, 'name' => 'Lucía', 'username' => 'lucia', 'password' => 'secreto3', 'role' => 'cajero', 'active' => true,
        ]);
        $this->assertContains('10:00', $slots());
        $book('10:00', ['user_id' => $lucia->id])->assertCreated()->assertJsonPath('staff.name', 'Lucía');
        $this->assertNotContains('10:00', $slots());
        $this->assertContains('10:30', $slots(['user_id' => $lucia->id]));

        $client()->getJson('/api/client/appointments')->assertOk()->assertJsonCount(2);
        Auth::forgetGuards();
        $this->withToken($beto)->getJson('/api/client/appointments')->assertOk()->assertJsonCount(0);
        Auth::forgetGuards();

        // El negocio la ve en su agenda como cita de la APP y la marca atendida: cuenta como visita.
        Sanctum::actingAs($admin);
        $this->getJson("/api/appointments?from={$day}&to={$day}")->assertOk()
            ->assertJsonPath('0.customer.name', 'Ana')->assertJsonPath('0.created_by', null);
        $this->putJson("/api/appointments/{$id}", ['status' => 'atendida'])->assertOk();
        Auth::forgetGuards();

        $client()->getJson('/api/client/membership')->assertOk()
            ->assertJsonPath('current.plan.name', 'Plan Escolar')
            ->assertJsonPath('current.status', 'activa')
            ->assertJsonPath('current.days_left', 30)
            ->assertJsonPath('next', null)
            ->assertJsonPath('plans.0.name', 'Plan Escolar')
            ->assertJsonPath('visits_count', 1)
            ->assertJsonPath('visits.0.type', 'cita')
            ->assertJsonPath('visits.0.title', 'Engargolado');

        // Salir revoca el token.
        $client()->postJson('/api/client/logout')->assertOk();
        Auth::forgetGuards();
        $client()->getJson('/api/client/me')->assertUnauthorized();
    }
}
