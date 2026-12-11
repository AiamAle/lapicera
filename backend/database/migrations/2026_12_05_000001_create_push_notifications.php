<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6 (requerimiento B4): notificaciones push de la APP del cliente.
 * - push_subscriptions: cada celular o navegador donde el cliente activó los avisos.
 * - promotions: lo que manda el negocio; también se ve en el Inicio de la APP.
 * - appointments.reminder_sent_at: para mandar una sola vez el recordatorio de un día antes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            // URL del servicio de push de ese navegador (Firebase en Android, Apple en iPhone…).
            $table->string('endpoint', 500)->unique();
            $table->string('p256dh', 100);
            $table->string('auth', 50);
            $table->timestamps();
        });

        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained();
            $table->string('title', 60);
            $table->string('body', 200);
            // A cuántos celulares llegó al mandarla.
            $table->unsignedInteger('sent_count')->default(0);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['business_id', 'created_at']);
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->timestamp('reminder_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn('reminder_sent_at');
        });
        Schema::dropIfExists('promotions');
        Schema::dropIfExists('push_subscriptions');
    }
};
