<?php

namespace Database\Seeders;

use App\Models\Supplier;
use Illuminate\Database\Seeder;

class SupplierSeeder extends Seeder
{
    public function run(): void
    {
        Supplier::create([
            'name' => 'Distribuidora de Papelera del Norte',
            'contact_name' => 'Roberto Salinas',
            'phone' => '55-2233-4455',
            'email' => 'ventas@papeleradelnorte.mx',
        ]);

        Supplier::create([
            'name' => 'Dulces y Botanas del Centro',
            'contact_name' => 'Marisol Reyes',
            'phone' => '55-6677-8899',
            'email' => 'pedidos@dulcesdelcentro.mx',
        ]);
    }
}
