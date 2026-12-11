<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Escritura', 'department' => 'papeleria'],
            ['name' => 'Cuadernos', 'department' => 'papeleria'],
            ['name' => 'Marcadores', 'department' => 'papeleria'],
            ['name' => 'Papelería', 'department' => 'papeleria'],
            ['name' => 'Dulces', 'department' => 'consumibles'],
            ['name' => 'Refrescos', 'department' => 'consumibles'],
            ['name' => 'Galletas', 'department' => 'consumibles'],
            ['name' => 'Calcetas Escolares', 'department' => 'calceteria'],
        ];

        // firstOrCreate por nombre: en una instalación nueva, la migración de
        // agosto 2026 (expand_categories_departments) ya siembra "Escritura"
        // antes de que este seeder corra — sin esto, "php artisan migrate:fresh
        // --seed" la duplicaría.
        foreach ($categories as $category) {
            Category::firstOrCreate(['name' => $category['name']], $category);
        }
    }
}
