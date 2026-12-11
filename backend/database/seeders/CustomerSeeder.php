<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    /**
     * Cliente de ejemplo con historial de compras ($6050 en los últimos 6
     * meses). Desde que el saldo de cliente frecuente se gana al instante
     * con membresía (la mitad de su descuento en cada compra), estas ventas
     * viejas no le dan saldo: para probarlo, asígnale una membresía y
     * cóbrale en el Punto de Venta. Las ventas se insertan con fecha pasada
     * directamente (no pasan por SaleController) y a propósito NO
     * descuentan stock — son solo historial de ejemplo.
     */
    public function run(): void
    {
        $juan = Customer::create([
            'customer_number' => 'TEMP',
            'name' => 'Juan Ontiveros',
            'phone' => '55-1122-3344',
            'enrolled_at' => now()->subMonths(7)->startOfMonth()->toDateString(),
            'active' => true,
        ]);
        $juan->update(['customer_number' => 'CLI-'.str_pad((string) $juan->id, 4, '0', STR_PAD_LEFT)]);

        $cuaderno = Product::where('name', 'Cuaderno profesional 100 h.')->first();
        $marcadores = Product::where('name', 'Marcadores fluorescentes x4')->first();
        $calcetas = Product::where('name', 'Calcetas escolares blancas (par)')->first();
        $pegamento = Product::where('name', 'Pegamento en barra 20g')->first();
        $lapiz = Product::where('name', 'Lápiz HB #2')->first();

        // Tres compras dentro del periodo ya cerrado (hace 4-6 meses), que
        // suman exactamente $6000 -- las cantidades son grandes a propósito
        // nada más para cuadrar el número del ejemplo, no representan una
        // sola visita típica.
        $this->backdatedSale($juan, now()->subMonths(6)->addDays(5), [
            [$cuaderno, 40], // 40 x $45.00 = $1800.00
        ]);
        $this->backdatedSale($juan, now()->subMonths(4)->addDays(10), [
            [$marcadores, 20], // 20 x $85.00 = $1700.00
            [$calcetas, 20],   // 20 x $35.00 = $700.00
        ]);
        $this->backdatedSale($juan, now()->subMonths(2)->addDays(15), [
            [$cuaderno, 20],   // 20 x $45.00 = $900.00
            [$pegamento, 50],  // 50 x $18.00 = $900.00
        ]);

        // Una compra dentro del periodo actual (todavía abierto), para que
        // se vea "current_period_spent" con algo aparte de lo ya acumulado.
        $this->backdatedSale($juan, now()->subDays(10), [
            [$lapiz, 10], // 10 x $5.00 = $50.00
        ]);

        // Un par de clientes más, recién dados de alta (sin historial
        // todavía), para probar la búsqueda/lista con más de un resultado.
        foreach ([
            ['name' => 'Ana López', 'phone' => '55-9988-7766'],
            ['name' => 'Roberto Salinas Jr.', 'phone' => '55-4433-2211'],
        ] as $data) {
            $c = Customer::create([
                'customer_number' => 'TEMP',
                'name' => $data['name'],
                'phone' => $data['phone'],
                'enrolled_at' => now()->toDateString(),
                'active' => true,
            ]);
            $c->update(['customer_number' => 'CLI-'.str_pad((string) $c->id, 4, '0', STR_PAD_LEFT)]);
        }
    }

    /** @param array<array{0: Product, 1: int}> $items */
    private function backdatedSale(Customer $customer, \Illuminate\Support\Carbon $date, array $items): void
    {
        $subtotal = 0;
        foreach ($items as [$product, $qty]) {
            $subtotal += round($product->sale_price * $qty, 2);
        }

        $sale = new Sale();
        $sale->forceFill([
            'folio' => 'DEMO-'.$date->format('Ymd').'-'.$customer->id,
            'user_id' => 1, // admin
            'customer_id' => $customer->id,
            'subtotal' => $subtotal,
            'tax_total' => 0,
            'discount_total' => 0,
            'total' => $subtotal,
            'payment_method' => 'efectivo',
            'amount_received' => $subtotal,
            'change_given' => 0,
            'status' => 'completada',
            'created_at' => $date,
            'updated_at' => $date,
        ]);
        $sale->save();

        foreach ($items as [$product, $qty]) {
            SaleItem::create([
                'sale_id' => $sale->id,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => $qty,
                'unit_price' => $product->sale_price,
                'subtotal' => round($product->sale_price * $qty, 2),
            ]);
        }
    }
}
