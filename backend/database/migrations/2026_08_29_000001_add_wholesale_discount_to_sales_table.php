<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Descuento por mayoreo (a pedido): 5% en líneas de 6 piezas o más del
     * mismo producto, 12% en líneas de 12 piezas o más — solo cuando el cajero
     * marca la venta como "por mayoreo" en el Punto de Venta. Columna aparte
     * de discount_total (que es el descuento por promoción de cliente
     * frecuente) para que el ticket pueda mostrar cada uno por su nombre,
     * incluso si ambos aplican a la misma venta.
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('wholesale_discount_total', 10, 2)->default(0)->after('discount_total');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('wholesale_discount_total');
        });
    }
};
