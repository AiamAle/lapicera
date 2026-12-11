<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Saldo de cliente frecuente: con membresía, cada compra gana al instante la mitad de su descuento. */
class LoyaltyTest extends TestCase
{
    use RefreshDatabase;

    public function test_con_membresia_gana_la_mitad_de_su_descuento_al_instante(): void
    {
        $admin = User::create([
            'business_id' => 1, 'name' => 'Admin', 'username' => 'admin_a',
            'password' => 'secreto1', 'role' => 'admin', 'active' => true,
        ]);
        Sanctum::actingAs($admin);

        $category = $this->postJson('/api/categories', ['name' => 'Cuadernos', 'department' => 'papeleria'])->json();
        $product = $this->postJson('/api/products', [
            'category_id' => $category['id'], 'name' => 'Cuaderno', 'purchase_price' => 50, 'sale_price' => 100,
            'tax_rate' => 0, 'stock' => 50, 'min_stock' => 1,
        ])->assertCreated()->json();
        $ana = $this->postJson('/api/customers', ['name' => 'Ana'])->json();
        $sell = fn (array $extra = []) => $this->postJson('/api/sales', [
            'items' => [['product_id' => $product['id'], 'quantity' => 1]],
            'payment_method' => 'tarjeta',
            'customer_id' => $ana['id'],
        ] + $extra);
        $balance = fn () => $this->getJson("/api/customers/{$ana['id']}/balance")->assertOk();

        // Sin membresía no gana saldo.
        $sell()->assertCreated()->assertJsonPath('loyalty_earned', '0.00');
        $balance()->assertJson(['available' => 0, 'earn_percent' => 0]);

        // Con un plan del 10% gana el 5% de cada compra, al momento.
        $plan = $this->postJson('/api/membership-plans', [
            'name' => 'Plan Escolar', 'price' => 200, 'duration_days' => 30, 'discount_percent' => 10,
        ])->json();
        $this->postJson('/api/memberships', [
            'customer_id' => $ana['id'], 'membership_plan_id' => $plan['id'], 'payment_method' => 'efectivo',
        ])->assertCreated();
        $earning = $sell()->assertCreated()->assertJsonPath('loyalty_earned', '5.00')->json();
        $balance()->assertJson(['available' => 5, 'earn_percent' => 5]);

        // En la siguiente compra lo usa como descuento, y gana sobre lo que sí pagó.
        $sell(['apply_loyalty_discount' => true])->assertCreated()
            ->assertJsonPath('discount_total', '5.00')
            ->assertJsonPath('total', '95.00')
            ->assertJsonPath('loyalty_earned', '4.75');
        $balance()->assertJson(['accrued_total' => 9.75, 'redeemed_total' => 5, 'available' => 4.75]);

        // Cancelar una venta regresa lo que esa venta ganó.
        $this->postJson("/api/sales/{$earning['id']}/cancel", ['reason' => 'prueba'])->assertOk();
        $balance()->assertJson(['accrued_total' => 4.75, 'available' => 0]);
    }
}
