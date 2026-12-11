<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5 (requerimiento B1): el cliente entra a la APP de su papelería con
 * su teléfono o correo y una contraseña. Las dos columnas son opcionales: un
 * cliente dado de alta en el mostrador no entra a la APP hasta que el
 * negocio le pone contraseña en «Clientes».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('email')->nullable();
            $table->string('password')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['email', 'password']);
        });
    }
};
