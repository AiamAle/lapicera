<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A pedido: un proveedor debe poder borrarse aunque ya tenga compras
     * registradas, sin tener que borrar esas compras. Antes purchases.
     * supplier_id era NOT NULL con restrictOnDelete (bloqueaba el borrado);
     * ahora se permite null, así SupplierController::destroy() puede
     * desligar las compras (igual que ya hace con los productos) en vez de
     * bloquear. Las compras en sí NO se tocan, solo pierden la referencia
     * al proveedor borrado.
     */
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable(false)->change();
        });
    }
};
