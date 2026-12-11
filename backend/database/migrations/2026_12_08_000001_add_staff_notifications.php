<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 8: avisos push también para el personal del negocio.
 *
 * - push_subscriptions: un celular ahora puede ser de un cliente (customer_id)
 *   o de un trabajador (user_id). Sin ->constrained() en user_id: SQLite no
 *   deja agregar una columna con REFERENCES a una tabla que ya existe.
 * - Marcas para no repetir avisos: recordatorio al empleado (uno por cita),
 *   membresía por vencer (uno por periodo) y suscripción por vencer (uno por
 *   cada fecha pagada). «Producto por agotarse» no necesita marca: se avisa
 *   en la venta que lo deja en su mínimo o en cero.
 */
return new class extends Migration
{
    public function up(): void
    {
        // En dos pasos: en SQLite, change() reconstruye la tabla y conviene hacerlo antes de agregar columnas.
        Schema::table('push_subscriptions', fn (Blueprint $table) => $table->foreignId('customer_id')->nullable()->change());
        Schema::table('push_subscriptions', fn (Blueprint $table) => $table->foreignId('user_id')->nullable()->index());

        Schema::table('appointments', function (Blueprint $table) {
            $table->timestamp('staff_reminder_sent_at')->nullable();
        });

        Schema::table('memberships', function (Blueprint $table) {
            $table->timestamp('expiry_notified_at')->nullable();
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->date('expiry_notified_for')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('businesses', fn (Blueprint $table) => $table->dropColumn('expiry_notified_for'));
        Schema::table('memberships', fn (Blueprint $table) => $table->dropColumn('expiry_notified_at'));
        Schema::table('appointments', fn (Blueprint $table) => $table->dropColumn('staff_reminder_sent_at'));

        // Los avisos del personal se borran: customer_id vuelve a ser obligatorio.
        DB::table('push_subscriptions')->whereNull('customer_id')->delete();
        Schema::table('push_subscriptions', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
            $table->dropColumn('user_id');
            $table->foreignId('customer_id')->nullable(false)->change();
        });
    }
};
