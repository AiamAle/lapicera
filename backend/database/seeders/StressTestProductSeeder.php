<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Genera productos de prueba (5000 por default) para reproducir el
 * catálogo grande que causó el "congelamiento" (ver conversación: 900
 * productos + fotos + servidor de un solo hilo). NO se agrega a
 * DatabaseSeeder — se corre aparte y a propósito, contra una COPIA de la
 * base real, nunca la de producción:
 *
 *   1. Copia tu database.sqlite real a otro nombre (respaldo).
 *   2. Copia esa copia de vuelta como database.sqlite "de pruebas" — o
 *      simplemente usa una base nueva vacía si solo quieres medir la
 *      carga, sin tus productos reales de por medio.
 *   3. php artisan db:seed --class=StressTestProductSeeder
 *   4. Prueba el sistema (Productos, Inventario, POS) con esa base.
 *   5. Cuando termines, vuelve a poner tu database.sqlite real (el
 *      respaldo del paso 1) y listo — nunca se tocó la real.
 *
 * Si en vez de eso corriste esto SOBRE tu base real por accidente, para
 * quitar solo lo de prueba (no toca tus productos reales):
 *   DELETE FROM products WHERE sku LIKE 'STRESS-%';
 */
class StressTestProductSeeder extends Seeder
{
    /** Cuántos productos de prueba generar — cambia este número si quieres probar con otra cantidad. */
    private const TOTAL = 5000;

    /** Placeholder de foto — mismo que sirve /products/{id}/photo para simular fotos reales sin pesar el repo. */
    private const PLACEHOLDER_PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    public function run(): void
    {
        // Sin sesión no hay filtro por negocio: se acota a mano al negocio #1
        // para no mezclar categorías de otros negocios.
        $businessId = DB::table('businesses')->orderBy('id')->value('id');
        $categoryIds = Category::where('business_id', $businessId)->pluck('id');
        if ($categoryIds->isEmpty()) {
            $categoryIds = collect([Category::forceCreate(['name' => 'Prueba de carga', 'department' => 'papeleria', 'business_id' => $businessId])->id]);
        }

        $placeholderPath = 'products/stress-test-placeholder.jpg';
        if (! Storage::disk('public')->exists($placeholderPath)) {
            Storage::disk('public')->put($placeholderPath, base64_decode(self::PLACEHOLDER_PIXEL));
        }

        // Nombres/adjetivos combinados a mano (sin Faker: es dependencia de
        // "require-dev", puede que no esté instalada si el negocio corrió
        // "composer install --no-dev" — esto no depende de eso).
        $nombres = ['Cuaderno', 'Libreta', 'Lápiz', 'Pluma', 'Marcador', 'Borrador', 'Sacapuntas', 'Regla', 'Tijeras', 'Pegamento', 'Carpeta', 'Folder', 'Hoja', 'Cinta', 'Plumón', 'Corrector', 'Engrapadora', 'Clip', 'Mochila', 'Colores'];
        $adjetivos = ['profesional', 'escolar', 'chico', 'grande', 'de lujo', 'básico', 'triangular', 'metálico', 'de colores', 'clásico'];
        $ahora = now();

        // Igual que el bug real (~80% de los productos con foto) — sin
        // fotos el freeze no se reproduce, así que la mayoría las necesita.
        collect(range(1, self::TOTAL))
            ->map(function (int $i) use ($businessId, $categoryIds, $nombres, $adjetivos, $ahora, $placeholderPath) {
                $conFoto = $i % 5 !== 0; // ~80% con foto
                $precioCompra = round(mt_rand(500, 20000) / 100, 2);

                return [
                    'business_id' => $businessId,
                    'category_id' => $categoryIds[$i % $categoryIds->count()],
                    'supplier_id' => null,
                    'name' => $nombres[$i % count($nombres)].' '.$adjetivos[$i % count($adjetivos)].' #'.$i,
                    'barcode' => sprintf('9999%09d', $i),
                    'sku' => sprintf('STRESS-%05d', $i),
                    'purchase_price' => $precioCompra,
                    'sale_price' => round($precioCompra * 1.8, 2),
                    'tax_rate' => 0.16,
                    'stock' => mt_rand(0, 100),
                    'min_stock' => 5,
                    'image_path' => $conFoto ? $placeholderPath : null,
                    'active' => true,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            })
            ->chunk(500)
            ->each(fn ($chunk) => Product::insert($chunk->all()));

        $this->command?->info(self::TOTAL.' productos de prueba creados (sku STRESS-00001..STRESS-'.self::TOTAL.').');
    }
}
