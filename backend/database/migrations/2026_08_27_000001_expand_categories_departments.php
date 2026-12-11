<?php

use App\Models\Category;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La tienda ahora maneja dos "ramos" nuevos además de papelería y
     * abarrotes: Textil y Regalos (requerimientos de agosto 2026). El enum
     * original (CHECK a nivel de columna, solo papeleria/consumibles/
     * calceteria) no se puede ampliar sin reconstruir la tabla, así que se
     * cambia a string simple; los valores permitidos se siguen validando en
     * CategoryController, igual que antes — nada más se relaja la columna.
     */
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('department', 20)->default('papeleria')->change();
        });

        // Categorías nuevas pedidas por el cliente. firstOrCreate por nombre:
        // si alguna ya existía (ej. "Escritura", sembrada desde Fase 1), no se
        // duplica ni se toca su department actual.
        $nuevas = [
            // Ramo papelero
            ['name' => 'Escritura', 'department' => 'papeleria'],
            ['name' => 'Organización y archivo', 'department' => 'papeleria'],
            ['name' => 'Tecnología', 'department' => 'papeleria'],
            ['name' => 'Materiales de manualidades', 'department' => 'papeleria'],
            ['name' => 'Otros artículos escolares', 'department' => 'papeleria'],
            // Ramo abarrotero
            ['name' => 'Granos, semillas y canasta básica', 'department' => 'consumibles'],
            ['name' => 'Abarrotes comestibles y enlatados', 'department' => 'consumibles'],
            ['name' => 'Bebidas', 'department' => 'consumibles'],
            ['name' => 'Botanas y snacks', 'department' => 'consumibles'],
            ['name' => 'Productos de higiene y limpieza', 'department' => 'consumibles'],
            ['name' => 'Alimentos y productos especiales', 'department' => 'consumibles'],
            // Ramo textil
            ['name' => 'Chamarras invierno', 'department' => 'textil'],
            ['name' => 'Chamarras verano', 'department' => 'textil'],
            ['name' => 'Camisas invierno', 'department' => 'textil'],
            ['name' => 'Camisas verano', 'department' => 'textil'],
            ['name' => 'Playeras verano', 'department' => 'textil'],
            ['name' => 'Playeras invierno', 'department' => 'textil'],
            ['name' => 'Pantalones verano', 'department' => 'textil'],
            ['name' => 'Pantalones invierno', 'department' => 'textil'],
            ['name' => 'Ropa interior dama', 'department' => 'textil'],
            ['name' => 'Ropa interior caballero', 'department' => 'textil'],
            ['name' => 'Ropa interior niña', 'department' => 'textil'],
            ['name' => 'Ropa interior niño', 'department' => 'textil'],
            ['name' => 'Ropa escolar', 'department' => 'textil'],
            ['name' => 'Ropa de fiesta dama', 'department' => 'textil'],
            ['name' => 'Ropa de fiesta caballero', 'department' => 'textil'],
            ['name' => 'Ropa de fiesta niña', 'department' => 'textil'],
            ['name' => 'Ropa de fiesta niño', 'department' => 'textil'],
            ['name' => 'Accesorios dama', 'department' => 'textil'],
            ['name' => 'Accesorios caballero', 'department' => 'textil'],
            ['name' => 'Accesorios niña', 'department' => 'textil'],
            ['name' => 'Accesorios niños', 'department' => 'textil'],
            // Calcetín — se agrupa en Calcetería, junto con "Calcetas
            // Escolares": ya existía ese department específicamente para
            // calcetas, y estos son más calcetas (por público), no otra cosa.
            ['name' => 'Calcetín dama', 'department' => 'calceteria'],
            ['name' => 'Calcetín caballero', 'department' => 'calceteria'],
            ['name' => 'Calcetín niña', 'department' => 'calceteria'],
            ['name' => 'Calcetín niño', 'department' => 'calceteria'],
            // Regalos
            ['name' => 'Belleza', 'department' => 'regalos'],
            ['name' => 'Hogar', 'department' => 'regalos'],
            ['name' => 'Juegos y entretenimiento', 'department' => 'regalos'],
            ['name' => 'Actividades y deportes', 'department' => 'regalos'],
            ['name' => 'Moda y accesorios', 'department' => 'regalos'],
        ];

        foreach ($nuevas as $cat) {
            Category::firstOrCreate(['name' => $cat['name']], ['department' => $cat['department']]);
        }
    }

    public function down(): void
    {
        // No se borran las categorías sembradas (puede que ya haya productos
        // reales usándolas) — solo se intenta regresar la columna al enum
        // original. Si ya hay filas con 'textil'/'regalos' esto va a fallar
        // por el CHECK, lo cual es preferible a corromper datos en silencio.
        Schema::table('categories', function (Blueprint $table) {
            $table->enum('department', ['papeleria', 'consumibles', 'calceteria'])
                ->default('papeleria')
                ->change();
        });
    }
};
