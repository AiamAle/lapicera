<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 7: cada negocio le paga una mensualidad al administrador de Lapicera.
 * - businesses.paid_until: hasta qué día tiene pagado. null = sin vencimiento
 *   (los negocios que ya existían, hasta que el administrador los renueve).
 * - subscription_codes: cada pago. Un ID para registrar un negocio nuevo se
 *   llena con business_id y used_at al usarse; una renovación desde el panel
 *   nace ya usada por ese negocio. Sirve de historial de lo cobrado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->date('paid_until')->nullable();
        });

        Schema::create('subscription_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->unsignedTinyInteger('months')->default(1);
            $table->decimal('amount', 10, 2);
            // A quién se le cobró, ej. "Papelería El Lápiz — efectivo".
            $table->string('note')->nullable();
            $table->foreignId('business_id')->nullable()->constrained();
            $table->timestamp('used_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_codes');

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('paid_until');
        });
    }
};
