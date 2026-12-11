<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;

class PurchaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('username', 'admin')->first();
        $papelera = Supplier::where('name', 'Distribuidora de Papelera del Norte')->first();
        $dulces = Supplier::where('name', 'Dulces y Botanas del Centro')->first();

        // Producto de ejemplo a tasa 0%: los libros sí son tasa 0% de
        // verdad en México (a diferencia de dulces/refrescos, que son
        // 16%), así que un diccionario es un ejemplo realista para que el
        // reporte de compras muestre ambas columnas con datos reales.
        $diccionario = Product::firstOrCreate(
            ['barcode' => '7501009000001'],
            [
                'category_id' => Category::where('name', 'Papelería')->value('id'),
                'supplier_id' => $papelera->id,
                'name' => 'Diccionario escolar',
                'sku' => 'SKU-DIC-01',
                'purchase_price' => 60.00,
                'sale_price' => 95.00,
                'tax_rate' => 0,
                'stock' => 10,
                'min_stock' => 3,
                'active' => true,
            ],
        );

        $cuaderno = Product::where('name', 'Cuaderno profesional 100 h.')->first();
        $dulce = Product::where('name', 'Paleta de dulce surtida')->first();
        $refresco = Product::where('name', 'Refresco de cola 600ml')->first();

        $this->recordPurchase($papelera, $admin, now()->subDays(20)->toDateString(), [
            ['product' => $cuaderno, 'quantity' => 30, 'unit_cost' => 25.00],
            ['product' => $diccionario, 'quantity' => 10, 'unit_cost' => 60.00],
        ]);

        $this->recordPurchase($dulces, $admin, now()->subDays(8)->toDateString(), [
            ['product' => $dulce, 'quantity' => 100, 'unit_cost' => 3.00],
            ['product' => $refresco, 'quantity' => 40, 'unit_cost' => 12.00],
        ]);
    }

    /** @param array<array{product: Product, quantity: int, unit_cost: float}> $items */
    private function recordPurchase(Supplier $supplier, User $user, string $date, array $items): void
    {
        $subtotal16 = 0;
        $subtotal0 = 0;

        foreach ($items as $item) {
            $lineSubtotal = round($item['unit_cost'] * $item['quantity'], 2);
            if ((float) $item['product']->tax_rate > 0) {
                $subtotal16 += $lineSubtotal;
            } else {
                $subtotal0 += $lineSubtotal;
            }
        }

        $purchase = Purchase::create([
            'supplier_id' => $supplier->id,
            'purchase_date' => $date,
            'notes' => 'Compra de ejemplo (datos de prueba)',
            'subtotal_16' => round($subtotal16, 2),
            'subtotal_0' => round($subtotal0, 2),
            'total' => round($subtotal16 + $subtotal0, 2),
            'created_by' => $user->id,
        ]);

        foreach ($items as $item) {
            $lineSubtotal = round($item['unit_cost'] * $item['quantity'], 2);

            PurchaseItem::create([
                'purchase_id' => $purchase->id,
                'product_id' => $item['product']->id,
                'product_name' => $item['product']->name,
                'tax_rate' => $item['product']->tax_rate,
                'quantity' => $item['quantity'],
                'unit_cost' => $item['unit_cost'],
                'subtotal' => $lineSubtotal,
            ]);

            $item['product']->increment('stock', $item['quantity']);

            StockMovement::create([
                'product_id' => $item['product']->id,
                'type' => 'entrada',
                'quantity_change' => $item['quantity'],
                'user_id' => $user->id,
                'notes' => "Compra #{$purchase->id} (ejemplo)",
            ]);
        }
    }
}
