<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use App\Support\WebPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Fase 8: avisos push al personal (cita nueva, aviso de un trabajador, producto
 * por agotarse, recordatorio una hora antes, mensualidad por vencer) y al
 * cliente (saldo ganado, membresía por vencer).
 */
class StaffNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_avisos_al_personal_y_al_cliente(): void
    {
        [$public, $private] = WebPush::newKeyPair();
        config([
            'services.webpush.public_key' => WebPush::base64url($public),
            'services.webpush.private_key' => WebPush::base64url($private),
        ]);
        Http::fake(['https://fcm.googleapis.com/*' => Http::response('', 201)]);
        $browser = fn (string $phone) => ['endpoint' => "https://fcm.googleapis.com/fcm/send/{$phone}", 'keys' => [
            'p256dh' => WebPush::base64url(WebPush::newKeyPair()[0]),
            'auth' => WebPush::base64url(random_bytes(16)),
        ]];
        // Cuántos avisos le han llegado a cada celular: [dueño, Beto, Ana].
        $sent = fn () => array_map(
            fn (string $phone) => Http::recorded(fn ($request) => $request->url() === "https://fcm.googleapis.com/fcm/send/{$phone}")->count(),
            ['dueno', 'beto', 'ana'],
        );
        $as = function (User $user) {
            Auth::forgetGuards();
            Sanctum::actingAs($user);
        };

        $admin = User::create([
            'business_id' => 1, 'name' => 'Dueño', 'username' => 'dueno',
            'password' => 'secreto1', 'role' => 'admin', 'active' => true,
        ]);
        $beto = User::create([
            'business_id' => 1, 'name' => 'Beto', 'username' => 'beto',
            'password' => 'secreto1', 'role' => 'cajero', 'active' => true,
        ]);

        // El dueño y Beto activan los avisos en su celular; /me trae la llave pública.
        $as($admin);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('push_key', WebPush::base64url($public));
        $this->postJson('/api/push-subscriptions', $browser('dueno'))->assertCreated();
        $hours = array_fill(0, 7, ['closed' => false, 'open' => '09:00', 'close' => '19:00']);
        $this->putJson('/api/business', ['name' => 'Lapicera', 'primary_color' => '#2563eb', 'opening_hours' => $hours])->assertOk();
        $service = $this->postJson('/api/services', ['name' => 'Engargolado', 'price' => 35, 'duration_minutes' => 30])->json();
        $ana = $this->postJson('/api/customers', ['name' => 'Ana', 'phone' => '4921071853', 'password' => 'anita123'])->assertCreated()->json();
        $category = $this->postJson('/api/categories', ['name' => 'Cuadernos', 'department' => 'papeleria'])->json();
        $product = $this->postJson('/api/products', [
            'category_id' => $category['id'], 'name' => 'Cuaderno', 'purchase_price' => 50, 'sale_price' => 100,
            'tax_rate' => 0, 'stock' => 6, 'min_stock' => 5,
        ])->assertCreated()->json();
        $plan = $this->postJson('/api/membership-plans', [
            'name' => 'Plan corto', 'price' => 50, 'duration_days' => 3, 'discount_percent' => 10,
        ])->json();
        $this->postJson('/api/memberships', [
            'customer_id' => $ana['id'], 'membership_plan_id' => $plan['id'], 'payment_method' => 'efectivo',
        ])->assertCreated();
        $as($beto);
        $this->postJson('/api/push-subscriptions', $browser('beto'))->assertCreated();

        // Ana aparta con Beto: les llega al dueño y a Beto. Si no elige a nadie, solo al dueño.
        Auth::forgetGuards();
        $token = $this->postJson('/api/client/login', ['business_id' => 1, 'login' => '4921071853', 'password' => 'anita123'])
            ->assertOk()->json('token');
        $client = fn () => $this->withToken($token);
        $client()->postJson('/api/client/push-subscriptions', $browser('ana'))->assertCreated();
        $day = today()->addDays(2)->toDateString();
        $client()->postJson('/api/client/appointments', [
            'service_id' => $service['id'], 'date' => $day, 'time' => '10:00', 'user_id' => $beto->id,
        ])->assertCreated();
        $this->assertSame([1, 1, 0], $sent());
        $client()->postJson('/api/client/appointments', ['service_id' => $service['id'], 'date' => $day, 'time' => '12:00'])
            ->assertCreated();
        $this->assertSame([2, 1, 0], $sent());

        // Lo que reporta un trabajador le llega al dueño; el aviso que deja el dueño para todos no manda nada.
        $as($beto);
        $this->postJson('/api/notices', ['type' => 'producto_solicitado', 'message' => 'Hojas de colores'])->assertCreated();
        $this->assertSame([3, 1, 0], $sent());
        $as($admin);
        $this->postJson('/api/notices', ['type' => 'aviso_admin', 'message' => 'Limpiar el mostrador'])->assertCreated();
        $this->assertSame([3, 1, 0], $sent());

        // Producto por agotarse: solo en la venta que lo deja en su mínimo (5) y en la que lo acaba.
        $sell = fn (int $quantity, ?int $customerId = null) => $this->postJson('/api/sales', [
            'items' => [['product_id' => $product['id'], 'quantity' => $quantity]],
            'payment_method' => 'tarjeta', 'customer_id' => $customerId,
        ])->assertCreated();
        $sell(1);
        $this->assertSame([4, 1, 0], $sent());
        // Ana tiene membresía: gana saldo y le llega el aviso (de 5 a 4 piezas ya no avisa al dueño).
        $sell(1, $ana['id'])->assertJsonPath('loyalty_earned', '5.00');
        $this->assertSame([4, 1, 1], $sent());
        $sell(3);
        $this->assertSame([4, 1, 1], $sent());
        $sell(1);
        $this->assertSame([5, 1, 1], $sent());

        // Las promociones son solo para los clientes, no para los celulares del personal.
        $this->postJson('/api/promotions', ['title' => '2x1 en copias', 'body' => 'Solo hoy.'])
            ->assertCreated()->assertJsonPath('sent_count', 1);
        $this->assertSame([5, 1, 2], $sent());

        // Por vencer (tres días o menos): la membresía de Ana a ella y la mensualidad de Lapicera al dueño. Una sola vez.
        Business::find(1)->update(['paid_until' => today()->addDays(2)]);
        $this->artisan('avisos:vencimientos')->assertSuccessful();
        $this->artisan('avisos:vencimientos')->assertSuccessful();
        $this->assertSame([6, 1, 3], $sent());

        // Una hora antes de la cita: a Beto la suya; la que no tiene a nadie asignado, al dueño. Una sola vez.
        $this->travelTo(today()->addDays(2)->setTime(9, 15));
        $this->artisan('citas:avisos-personal')->assertSuccessful();
        $this->artisan('citas:avisos-personal')->assertSuccessful();
        $this->assertSame([6, 2, 3], $sent());
        $this->travelTo(today()->setTime(11, 15));
        $this->artisan('citas:avisos-personal')->assertSuccessful();
        $this->assertSame([7, 2, 3], $sent());

        // Al cerrar sesión con su endpoint, el celular de Beto deja de recibir los avisos de su cuenta.
        $as($beto);
        $this->postJson('/api/logout', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/beto'])->assertOk();
        $this->assertDatabaseMissing('push_subscriptions', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/beto']);
        $this->assertDatabaseHas('push_subscriptions', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/dueno']);
    }
}
