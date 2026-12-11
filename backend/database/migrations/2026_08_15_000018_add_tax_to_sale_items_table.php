<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            // Copia de la tasa del producto al momento de vender (igual que
            // product_name/unit_price) — si el producto cambia de tasa
            // después, el ticket viejo no debe cambiar retroactivamente.
            $table->decimal('tax_rate', 5, 4)->default(0)->after('unit_price');
            // Porción de IVA ya incluida en "subtotal" — el precio de venta
            // ya trae el IVA incluido (no se cobra aparte en el mostrador),
            // esto es solo el desglose para que el ticket lo muestre.
            $table->decimal('tax_amount', 10, 2)->default(0)->after('subtotal');
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn(['tax_rate', 'tax_amount']);
        });
    }
};
