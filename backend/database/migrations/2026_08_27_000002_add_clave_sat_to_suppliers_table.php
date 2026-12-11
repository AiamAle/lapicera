<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Clave de producto/servicio del catálogo SAT — la pide el dueño para
     * facturar. Un solo campo de texto libre, opcional (no todo proveedor
     * factura), sin formato forzado a nivel de columna.
     */
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('clave_sat', 20)->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('clave_sat');
        });
    }
};
