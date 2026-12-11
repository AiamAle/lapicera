<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            // Nuevo tipo: aviso que deja el administrador para todos los
            // trabajadores (ej. "limpiar el mostrador") — antes solo existían
            // los dos tipos que un trabajador reporta hacia el admin.
            $table->enum('type', ['observacion', 'producto_solicitado', 'aviso_admin'])->change();
        });
    }

    public function down(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->enum('type', ['observacion', 'producto_solicitado'])->change();
        });
    }
};
