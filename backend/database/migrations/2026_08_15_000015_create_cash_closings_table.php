<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_closings', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->decimal('opening_amount', 10, 2);
            // Desglose por método de pago: snapshot calculado en el servidor
            // al momento del corte (no se recalcula después, así el corte
            // queda como un documento fijo, igual que un ticket).
            $table->decimal('cash_sales', 10, 2);
            $table->decimal('card_sales', 10, 2);
            $table->decimal('transfer_sales', 10, 2);
            // Gastos/retiros del turno: [{description, amount}, ...]. Un
            // JSON en vez de una tabla aparte porque nunca se consulta ni
            // reporta por separado, solo se muestra junto con su corte.
            $table->json('expenses')->nullable();
            $table->decimal('expenses_total', 10, 2)->default(0);
            $table->decimal('expected_cash', 10, 2);
            $table->decimal('final_count', 10, 2);
            $table->decimal('difference', 10, 2);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_closings');
    }
};
