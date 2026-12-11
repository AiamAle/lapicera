<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            // 'observacion': avisos generales (persona sospechosa, problema
            // con el carácter de un cliente, etc.) — 'producto_solicitado':
            // un cliente pidió algo que no se vende, o sugerencia de qué
            // vender. Un solo tipo de tabla con esta bandera en vez de dos
            // tablas casi idénticas.
            $table->enum('type', ['observacion', 'producto_solicitado']);
            $table->text('message');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notices');
    }
};
