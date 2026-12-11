<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Fase 7: el rol del administrador de Lapicera. El enum original solo
            // aceptaba admin/cajero y SQLite lo hace cumplir con un CHECK.
            $table->enum('role', ['admin', 'cajero', 'superadmin'])->default('cajero')->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'cajero'])->default('cajero')->change();
        });
    }
};
