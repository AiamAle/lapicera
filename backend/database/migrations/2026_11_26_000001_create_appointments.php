<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4 (requerimiento A4): citas para los servicios del negocio, con el
 * empleado que las atiende y su estatus de atención.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('service_id')->constrained();
            // Empleado que la atiende; null mientras nadie la tenga asignada.
            $table->foreignId('user_id')->nullable()->constrained();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 20)->default('pendiente');
            $table->string('notes')->nullable();
            // Quién la agendó desde el mostrador; null cuando la agende el propio cliente (fase 5).
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['business_id', 'starts_at']);
            $table->index(['user_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
