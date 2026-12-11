<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A pedido: reemplaza el descuento fijo por mayoreo (5%/12% según
     * cantidad, aplicado a toda la venta) por un descuento de 0-100% que el
     * cajero elige POR PRODUCTO con la barra deslizable del carrito. Se
     * guarda por línea (igual que tax_rate/tax_amount) para que el ticket y
     * el historial puedan mostrar exactamente qué descuento tuvo cada
     * producto, no solo el total de la venta.
     *
     * La columna sales.wholesale_discount_total (que sigue sumando estos
     * descuentos) NO se renombra a propósito: renombrar una columna ya
     * usada en ventas reales es un riesgo innecesario para lo que gana en
     * claridad — el código ya deja bien documentado qué significa ahora.
     */
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->decimal('discount_percent', 5, 2)->default(0)->after('tax_amount');
            $table->decimal('discount_amount', 10, 2)->default(0)->after('discount_percent');
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn(['discount_percent', 'discount_amount']);
        });
    }
};
