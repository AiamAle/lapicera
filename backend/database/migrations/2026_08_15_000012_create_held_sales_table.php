<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('held_sales', function (Blueprint $table) {
            $table->id();
            // Nombre/referencia del cliente que apartó por WhatsApp — no es
            // necesariamente un customer_id, puede ser alguien sin cuenta.
            $table->string('reference_name');
            $table->string('note')->nullable();
            // [{product_id, quantity}, ...]. No reserva stock: es solo un
            // carrito guardado. El stock se valida hasta que de verdad se
            // cobra (igual que cualquier venta normal).
            // ponytail: si algún día hace falta reservar stock contra
            // sobreventa entre cajeros, aquí se agregaría expiración.
            $table->json('items');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('held_sales');
    }
};
