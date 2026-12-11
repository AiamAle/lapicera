<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A diferencia de MySQL/PostgreSQL, SQLite NO indexa automáticamente las
 * columnas de una llave foránea (`foreignId()->constrained()` solo agrega
 * la restricción, no un índice) — hay que agregarlo a mano. Estas son
 * justo las columnas que usan los JOIN de Reportes/Top Vendedores
 * (SaleController::bySeller, ProductController::bestSellers,
 * PurchaseController::report): sin índice, cada consulta tiene que
 * recorrer la tabla completa de ventas/compras para encontrar las filas
 * que hacen match, y eso se pone notoriamente lento según crece el
 * historial. No hace falta cambiar de motor de base de datos para esto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->index('sale_id');
            $table->index('product_id');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->index('user_id');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->index('category_id');
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->index('supplier_id');
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            $table->index('purchase_id');
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropIndex(['sale_id']);
            $table->dropIndex(['product_id']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['category_id']);
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropIndex(['supplier_id']);
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            $table->dropIndex(['purchase_id']);
            $table->dropIndex(['product_id']);
        });
    }
};
