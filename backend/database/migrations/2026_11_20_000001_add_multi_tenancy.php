<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SaaS multi-tenant: cada negocio registrado ve solo sus propios datos
 * (ver App\Models\Concerns\BelongsToBusiness). Todo lo que ya existía es
 * de la papelería original y pasa a ser el negocio #1, sin perder nada.
 *
 * Solo las tablas "raíz" llevan business_id; sale_items, purchase_items y
 * stock_movements se filtran a través de su venta/compra/producto.
 */
return new class extends Migration
{
    private const TABLES = [
        'users', 'categories', 'suppliers', 'products', 'customers', 'sales',
        'purchases', 'held_sales', 'notices', 'cash_openings', 'cash_closings',
    ];

    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        $businessId = DB::table('businesses')->insertGetId([
            'name' => 'Papelería Lapicera',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (self::TABLES as $name) {
            // Sin ->constrained(): SQLite no deja agregar una columna con
            // REFERENCES a una tabla que ya existe. El negocio siempre lo pone
            // la app desde el usuario autenticado, nunca el request.
            Schema::table($name, fn (Blueprint $table) => $table->foreignId('business_id')->nullable()->index());
            DB::table($name)->update(['business_id' => $businessId]);
        }

        // Lo que antes era único en toda la base ahora es único por negocio:
        // dos papelerías venden el mismo cuaderno con el mismo código de
        // barras, y cada una abre su propia caja el mismo día.
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['barcode']);
            $table->dropUnique(['sku']);
            $table->unique(['business_id', 'barcode']);
            $table->unique(['business_id', 'sku']);
        });

        Schema::table('cash_openings', function (Blueprint $table) {
            $table->dropUnique(['date']);
            $table->unique(['business_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('cash_openings', function (Blueprint $table) {
            $table->dropUnique(['business_id', 'date']);
            $table->unique('date');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['business_id', 'barcode']);
            $table->dropUnique(['business_id', 'sku']);
            $table->unique('barcode');
            $table->unique('sku');
        });

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['business_id']);
                $table->dropColumn('business_id');
            });
        }

        Schema::dropIfExists('businesses');
    }
};
