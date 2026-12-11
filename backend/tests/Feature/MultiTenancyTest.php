<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Lo más importante del SaaS multi-tenant: un negocio nunca ve ni toca
 * los datos de otro, aunque adivine ids. Correr con: php artisan test
 */
class MultiTenancyTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_negocio_no_ve_ni_toca_los_datos_de_otro(): void
    {
        // Negocio #1: la papelería original (lo crea la migración).
        $adminA = User::create([
            'business_id' => 1, 'name' => 'Admin A', 'username' => 'admin_a',
            'password' => 'secreto1', 'role' => 'admin', 'active' => true,
        ]);
        Sanctum::actingAs($adminA);
        $categoryA = $this->postJson('/api/categories', ['name' => 'Cuadernos', 'department' => 'papeleria'])
            ->assertCreated()->json();
        $productA = $this->postJson('/api/products', $this->product($categoryA['id'], 'Cuaderno A'))
            ->assertCreated()->json();
        $this->postJson('/api/sales', [
            'items' => [['product_id' => $productA['id'], 'quantity' => 1]],
            'payment_method' => 'efectivo',
            'amount_received' => 20,
        ])->assertCreated();

        // Negocio nuevo, registrado desde la pantalla pública (sin sesión).
        Auth::forgetGuards();
        $this->postJson('/api/register', [
            'business_name' => 'Papelería B', 'name' => 'Dueña B',
            'username' => 'duena_b', 'password' => 'secreto2',
            'subscription_code' => $this->subscriptionCode(),
        ])->assertCreated()->assertJsonPath('user.role', 'admin');
        $this->postJson('/api/login', ['username' => 'duena_b', 'password' => 'secreto2'])->assertOk();
        $adminB = User::where('username', 'duena_b')->firstOrFail();
        $this->assertNotEquals(1, $adminB->business_id);

        // B no ve nada de A, ni adivinando ids.
        Sanctum::actingAs($adminB);
        $this->getJson('/api/products')->assertOk()->assertJsonCount(0);
        $this->getJson("/api/products/{$productA['id']}")->assertNotFound();
        $this->getJson('/api/categories')->assertOk()->assertJsonCount(0);
        $this->getJson('/api/products/best-sellers')->assertOk()->assertJsonCount(0);
        $this->getJson('/api/sales')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/users')->assertOk()->assertJsonCount(1);
        $this->putJson("/api/users/{$adminA->id}", ['name' => 'Hackeado'])->assertNotFound();

        // No puede colgar un producto de la categoría de A...
        $this->postJson('/api/products', $this->product($categoryA['id'], 'Intruso'))
            ->assertUnprocessable()->assertJsonValidationErrors('category_id');

        // ...pero sí usar el mismo código de barras que A en su propio catálogo.
        $categoryB = $this->postJson('/api/categories', ['name' => 'Cuadernos', 'department' => 'papeleria'])
            ->assertCreated()->json();
        $this->postJson('/api/products', $this->product($categoryB['id'], 'Cuaderno B'))->assertCreated();

        // Cada negocio abre su propia caja el mismo día.
        $this->postJson('/api/cash-openings', ['opening_amount' => 300, 'date' => '2026-11-20'])->assertCreated();
        Sanctum::actingAs($adminA);
        $this->postJson('/api/cash-openings', ['opening_amount' => 500, 'date' => '2026-11-20'])
            ->assertCreated()->assertJsonPath('opening_amount', '500.00');

        // A sigue viendo solo lo suyo.
        $this->getJson('/api/products')->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Cuaderno A');
    }

    public function test_cada_negocio_configura_su_marca_y_sus_servicios(): void
    {
        $adminA = User::create([
            'business_id' => 1, 'name' => 'Admin A', 'username' => 'admin_a',
            'password' => 'secreto1', 'role' => 'admin', 'active' => true,
        ]);
        $cajeroA = User::create([
            'business_id' => 1, 'name' => 'Cajero A', 'username' => 'cajero_a',
            'password' => 'secreto1', 'role' => 'cajero', 'active' => true,
        ]);
        $this->postJson('/api/register', [
            'business_name' => 'Papelería B', 'name' => 'Dueña B',
            'username' => 'duena_b', 'password' => 'secreto2',
            'subscription_code' => $this->subscriptionCode(),
        ])->assertCreated()->assertJsonPath('user.business.name', 'Papelería B');
        $adminB = User::where('username', 'duena_b')->firstOrFail();

        // A cambia su marca y sus horarios; el cierre antes de la apertura no pasa.
        Sanctum::actingAs($adminA);
        $hours = array_fill(0, 7, ['closed' => false, 'open' => '09:00', 'close' => '19:00']);
        $this->putJson('/api/business', ['name' => 'Lapicera Centro', 'primary_color' => '#aa3300', 'opening_hours' => $hours])
            ->assertOk()->assertJsonPath('name', 'Lapicera Centro');
        $hours[0]['close'] = '08:00';
        $this->putJson('/api/business', ['name' => 'Lapicera Centro', 'primary_color' => '#aa3300', 'opening_hours' => $hours])
            ->assertUnprocessable()->assertJsonValidationErrors('opening_hours.0.close');
        $this->getJson('/api/me')->assertOk()->assertJsonPath('business.primary_color', '#aa3300');

        // Un cajero no cambia la marca.
        Sanctum::actingAs($cajeroA);
        $this->putJson('/api/business', ['name' => 'Otro', 'primary_color' => '#000000'])->assertForbidden();

        // Los servicios de B no se ven ni se tocan desde A, y la marca de B sigue igual.
        Sanctum::actingAs($adminB);
        $service = $this->postJson('/api/services', ['name' => 'Engargolado', 'price' => 35, 'duration_minutes' => 20])
            ->assertCreated()->json();
        $this->assertSame('Papelería B', $adminB->business()->first()->name);

        Sanctum::actingAs($adminA);
        $this->getJson('/api/services')->assertOk()->assertJsonCount(0);
        $this->putJson("/api/services/{$service['id']}", ['name' => 'Otro', 'price' => 1, 'duration_minutes' => 10])
            ->assertNotFound();
    }

    private function product(int $categoryId, string $name): array
    {
        return [
            'category_id' => $categoryId, 'name' => $name, 'barcode' => '7501000000001',
            'purchase_price' => 10, 'sale_price' => 20, 'tax_rate' => 0.16, 'stock' => 5, 'min_stock' => 1,
        ];
    }
}
