<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 (requerimiento A3): planes de membresía y su asignación a
 * clientes. Cada asignación o renovación es una fila nueva, así queda el
 * historial y la vigencia actual es la fila más reciente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained();
            $table->string('name');
            $table->decimal('price', 10, 2);
            $table->unsignedSmallInteger('duration_days');
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('membership_plan_id')->constrained();
            $table->date('starts_on');
            $table->date('ends_on');
            // Lo que se cobró y cómo: entra al corte de caja de ese día.
            $table->decimal('price_paid', 10, 2);
            $table->string('payment_method', 20);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['customer_id', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('membership_plans');
    }
};
