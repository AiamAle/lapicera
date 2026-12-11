<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // 'papeleria' | 'consumibles' | 'calceteria' — permite la "ventana exclusiva"
            // de dulces/refrescos/galletas/calcetas como un filtro, sin ser otro sistema.
            $table->enum('department', ['papeleria', 'consumibles', 'calceteria'])->default('papeleria');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
