<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\User;
use App\Support\WebPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Fase 6: notificaciones push — al confirmar la cita, promociones y recordatorio de un día antes. */
class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_avisos_de_cita_promociones_y_recordatorio(): void
    {
        [$public, $private] = WebPush::newKeyPair();
        config([
            'services.webpush.public_key' => WebPush::base64url($public),
            'services.webpush.private_key' => WebPush::base64url($private),
        ]);
        Http::fake([
            'https://fcm.googleapis.com/*' => Http::response('', 201),
            'https://web.push.apple.com/*' => Http::response('', 410),
        ]);

        $admin = User::create([
            'business_id' => 1, 'name' => 'Admin', 'username' => 'admin_a',
            'password' => 'secreto1', 'role' => 'admin', 'active' => true,
        ]);
        Sanctum::actingAs($admin);
        $hours = array_fill(0, 7, ['closed' => false, 'open' => '09:00', 'close' => '19:00']);
        $this->putJson('/api/business', ['name' => 'Lapicera', 'primary_color' => '#2563eb', 'opening_hours' => $hours])->assertOk();
        $service = $this->postJson('/api/services', ['name' => 'Engargolado', 'price' => 35, 'duration_minutes' => 30])->json();
        $this->postJson('/api/customers', ['name' => 'Ana', 'phone' => '4921071853', 'password' => 'anita123'])->assertCreated();
        Auth::forgetGuards();

        // Al entrar, la APP recibe la llave pública para activar los avisos.
        $token = $this->postJson('/api/client/login', ['business_id' => 1, 'login' => '4921071853', 'password' => 'anita123'])
            ->assertOk()->assertJsonPath('customer.push_key', WebPush::base64url($public))->json('token');
        $client = fn () => $this->withToken($token);
        $browser = fn (string $endpoint) => ['endpoint' => $endpoint, 'keys' => [
            'p256dh' => WebPush::base64url(WebPush::newKeyPair()[0]),
            'auth' => WebPush::base64url(random_bytes(16)),
        ]];

        // Solo servicios de push reales: el servidor le hace POST a esa URL.
        $client()->postJson('/api/client/push-subscriptions', $browser('https://192.168.0.10/admin'))->assertUnprocessable();
        $client()->postJson('/api/client/push-subscriptions', $browser('https://fcm.googleapis.com/fcm/send/android-ana'))->assertCreated();
        $client()->postJson('/api/client/push-subscriptions', $browser('https://web.push.apple.com/iphone-viejo'))->assertCreated();

        $id = $client()->postJson('/api/client/appointments', [
            'service_id' => $service['id'], 'date' => today()->addDays(2)->toDateString(), 'time' => '10:00',
        ])->assertCreated()->json('id');

        // El negocio la confirma: el aviso va cifrado y firmado (VAPID), y el iPhone que ya no existe (410) se borra.
        Auth::forgetGuards();
        Sanctum::actingAs($admin);
        $this->putJson("/api/appointments/{$id}", ['status' => 'confirmada'])->assertOk();
        Http::assertSent(fn ($request) => $request->url() === 'https://fcm.googleapis.com/fcm/send/android-ana'
            && $request->hasHeader('Content-Encoding', 'aes128gcm')
            && str_starts_with($request->header('Authorization')[0], 'vapid t='));
        $this->assertDatabaseCount('push_subscriptions', 1);

        // Promoción: llega al celular que queda y también se ve en la APP.
        $this->postJson('/api/promotions', ['title' => '2x1 en copias', 'body' => 'Solo este fin de semana.'])
            ->assertCreated()->assertJsonPath('sent_count', 1);
        $this->getJson('/api/promotions')->assertOk()
            ->assertJsonPath('subscribers', 1)->assertJsonPath('promotions.0.title', '2x1 en copias');
        Auth::forgetGuards();
        $client()->getJson('/api/client/promotions')->assertOk()->assertJsonPath('0.title', '2x1 en copias');

        // Recordatorio un día antes, una sola vez.
        $before = count(Http::recorded());
        $this->travelTo(today()->addDay()->setTime(11, 0));
        $this->artisan('citas:recordatorios')->assertSuccessful();
        $this->artisan('citas:recordatorios')->assertSuccessful();
        $this->assertCount($before + 1, Http::recorded());
        $this->assertNotNull(Appointment::withoutGlobalScopes()->find($id)->reminder_sent_at);

        // Al cerrar sesión con su endpoint, ese celular deja de recibir avisos de esta cuenta.
        Auth::forgetGuards();
        $client()->postJson('/api/client/logout', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/android-ana'])->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 0);
    }
}
