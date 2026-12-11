<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $papelera = Supplier::where('name', 'Distribuidora de Papelera del Norte')->first();
        $dulces = Supplier::where('name', 'Dulces y Botanas del Centro')->first();

        $catId = fn (string $name) => Category::where('name', $name)->value('id');

        $products = [
            ['category' => 'Escritura', 'supplier' => $papelera, 'name' => 'Lápiz HB #2', 'barcode' => '7501001234567', 'sku' => 'SKU-LP-02', 'purchase_price' => 2.50, 'sale_price' => 5.00, 'stock' => 3, 'min_stock' => 5],
            ['category' => 'Cuadernos', 'supplier' => $papelera, 'name' => 'Cuaderno profesional 100 h.', 'barcode' => '7501001234588', 'sku' => 'SKU-CD-01', 'purchase_price' => 25.00, 'sale_price' => 45.00, 'stock' => 24, 'min_stock' => 10],
            ['category' => 'Escritura', 'supplier' => $papelera, 'name' => 'Pluma gel azul', 'barcode' => '7501001234599', 'sku' => 'SKU-PL-03', 'purchase_price' => 8.00, 'sale_price' => 15.00, 'stock' => 0, 'min_stock' => 8],
            ['category' => 'Escritura', 'supplier' => $papelera, 'name' => 'Goma de borrar', 'barcode' => '7501001234123', 'sku' => 'SKU-GM-01', 'purchase_price' => 4.00, 'sale_price' => 8.00, 'stock' => 2, 'min_stock' => 10],
            ['category' => 'Marcadores', 'supplier' => $papelera, 'name' => 'Marcadores fluorescentes x4', 'barcode' => '7501001234456', 'sku' => 'SKU-MK-04', 'purchase_price' => 48.00, 'sale_price' => 85.00, 'stock' => 15, 'min_stock' => 5],
            ['category' => 'Papelería', 'supplier' => $papelera, 'name' => 'Cinta adhesiva', 'barcode' => '7501001234789', 'sku' => 'SKU-CN-01', 'purchase_price' => 6.50, 'sale_price' => 12.00, 'stock' => 4, 'min_stock' => 6],
            ['category' => 'Papelería', 'supplier' => $papelera, 'name' => 'Pegamento en barra 20g', 'barcode' => '7501001234001', 'sku' => 'SKU-PG-01', 'purchase_price' => 10.00, 'sale_price' => 18.00, 'stock' => 32, 'min_stock' => 12],
            ['category' => 'Papelería', 'supplier' => $papelera, 'name' => 'Tijeras escolares', 'barcode' => '7501001234002', 'sku' => 'SKU-TJ-01', 'purchase_price' => 12.00, 'sale_price' => 22.00, 'stock' => 18, 'min_stock' => 6],

            // Departamento "consumibles" y "calcetería" — misma tabla, filtro por categoría.
            ['category' => 'Dulces', 'supplier' => $dulces, 'name' => 'Paleta de dulce surtida', 'barcode' => '7501002000011', 'sku' => 'SKU-DZ-01', 'purchase_price' => 3.00, 'sale_price' => 5.00, 'stock' => 60, 'min_stock' => 20],
            ['category' => 'Refrescos', 'supplier' => $dulces, 'name' => 'Refresco de cola 600ml', 'barcode' => '7501002000028', 'sku' => 'SKU-RF-01', 'purchase_price' => 12.00, 'sale_price' => 18.00, 'stock' => 40, 'min_stock' => 15],
            ['category' => 'Galletas', 'supplier' => $dulces, 'name' => 'Galletas surtidas', 'barcode' => '7501002000035', 'sku' => 'SKU-GL-01', 'purchase_price' => 9.00, 'sale_price' => 15.00, 'stock' => 25, 'min_stock' => 10],
            ['category' => 'Calcetas Escolares', 'supplier' => $papelera, 'name' => 'Calcetas escolares blancas (par)', 'barcode' => '7501002000042', 'sku' => 'SKU-CE-01', 'purchase_price' => 20.00, 'sale_price' => 35.00, 'stock' => 20, 'min_stock' => 8],
        ];

        foreach ($products as $p) {
            Product::create([
                'category_id' => $catId($p['category']),
                'supplier_id' => $p['supplier']->id,
                'name' => $p['name'],
                'barcode' => $p['barcode'],
                'sku' => $p['sku'],
                'purchase_price' => $p['purchase_price'],
                'sale_price' => $p['sale_price'],
                'stock' => $p['stock'],
                'min_stock' => $p['min_stock'],
                'active' => true,
            ]);
        }
    }
}
