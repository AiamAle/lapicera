<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->date('purchase_date');
            $table->string('notes')->nullable();
            // Desglose por tasa de IVA — lo que pide el reporte mensual y
            // anual por proveedor. Se calcula sumando las líneas al momento
            // de registrar la compra (ver purchase_items.tax_rate).
            $table->decimal('subtotal_16', 10, 2)->default(0);
            $table->decimal('subtotal_0', 10, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('purchase_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
