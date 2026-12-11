<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bitácora inmutable de cada cambio de inventario (venta, cancelación,
        // ajuste manual, entrada de mercancía). Es lo que permite que una
        // cancelación "regrese" el stock de forma auditable, y en Fase 2
        // alimenta los reportes de más vendidos sin recalcular nada.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->enum('type', ['venta', 'cancelacion', 'ajuste', 'entrada']);
            $table->integer('quantity_change'); // positivo o negativo
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
