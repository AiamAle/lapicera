<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2 (requerimiento A2, branding): cada negocio configura su nombre,
 * logo, color, datos del ticket, horarios de atención y su catálogo de
 * servicios con precio y duración (lo que después se agenda).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('logo_path')->nullable();
            $table->string('primary_color', 7)->default('#2563eb');
            $table->string('address')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('rfc', 13)->nullable();
            // 7 días, lunes a domingo: [{closed, open: "HH:MM", close: "HH:MM"}, ...]
            $table->json('opening_hours')->nullable();
        });

        // Lo que antes estaba fijo en el frontend (STORE_INFO del ticket) pasa
        // a ser del negocio #1, así sus tickets salen igual que antes.
        $firstId = DB::table('businesses')->orderBy('id')->value('id');
        if ($firstId) {
            DB::table('businesses')->where('id', $firstId)->update([
                'address' => 'Vialidad Arroyo de la Plata #10, Centro, 98600 Guadalupe, Zac.',
                'phone' => '492 107 18 53',
            ]);
        }

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained();
            $table->string('name');
            $table->decimal('price', 10, 2);
            $table->unsignedSmallInteger('duration_minutes');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('services');

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['logo_path', 'primary_color', 'address', 'phone', 'rfc', 'opening_hours']);
        });
    }
};
