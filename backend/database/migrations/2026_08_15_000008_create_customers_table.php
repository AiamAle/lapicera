<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            // Número de cliente frecuente, ej. "CLI-0001" — se arma con el
            // id justo después de crear el registro (igual que el folio de
            // las ventas).
            $table->string('customer_number')->unique();
            $table->string('name');
            $table->string('phone')->nullable();
            // Desde cuándo cuentan sus periodos de 6 meses para acumular
            // el 2% — normalmente la fecha de alta.
            $table->date('enrolled_at');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
