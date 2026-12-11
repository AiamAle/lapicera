<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Antes el 16% se aplicaba fijo sobre toda la venta. En México no
            // todo se grava igual (ej. libros son tasa 0%), así que la tasa
            // ahora vive en cada producto: 0.16 (16%, default) o 0 (tasa 0%).
            $table->decimal('tax_rate', 5, 4)->default(0.16)->after('sale_price');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('tax_rate');
        });
    }
};
