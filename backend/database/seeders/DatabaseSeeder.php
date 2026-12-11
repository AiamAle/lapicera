<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            SupplierSeeder::class,
            CategorySeeder::class,
            ProductSeeder::class,
            CustomerSeeder::class,
            PurchaseSeeder::class,
        ]);

        // Los seeders corren sin sesión y sin eventos (WithoutModelEvents),
        // así que nada recibe business_id solo: los datos de prueba son del
        // negocio #1, el que crea la migración add_multi_tenancy.
        $businessId = DB::table('businesses')->orderBy('id')->value('id');
        foreach (['users', 'categories', 'suppliers', 'products', 'customers', 'sales',
            'purchases', 'held_sales', 'notices', 'cash_openings', 'cash_closings'] as $table) {
            DB::table($table)->whereNull('business_id')->update(['business_id' => $businessId]);
        }
    }
}
