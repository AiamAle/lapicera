<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Antes, recuperar o descartar una venta suspendida la borraba de la
     * tabla — no quedaba rastro. A pedido, ahora se conserva con un estado
     * ('activa' | 'recuperada' | 'descartada') para poder exportar un
     * historial de las que sí se vendieron o se cancelaron, no solo las
     * que siguen pendientes.
     */
    public function up(): void
    {
        Schema::table('held_sales', function (Blueprint $table) {
            $table->string('status', 20)->default('activa')->after('items');
            $table->timestamp('resolved_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('held_sales', function (Blueprint $table) {
            $table->dropColumn(['status', 'resolved_at']);
        });
    }
};
