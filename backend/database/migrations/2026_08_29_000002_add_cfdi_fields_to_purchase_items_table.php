<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Campos del "Conceptos" de una factura CFDI (a pedido, con foto de
     * ejemplo del dueño) para que el registro de la compra pueda capturar
     * lo mismo que trae la factura del proveedor:
     *  - clave_sat: "Clave del producto y/o servicio" del catálogo SAT
     *    (el dueño la llama indistintamente "clave SAT").
     *  - identificacion: "No. identificación" — clave interna del proveedor.
     *  - clave_unidad / unidad: "Clave de unidad" (ej. H87) y su
     *    descripción (ej. Pieza), catálogo de unidades del SAT.
     *  - discount: "Descuento" del concepto — se resta del importe
     *    (cantidad × costo unitario) antes de sumarlo a subtotal_16/0.
     *  - is_tax_object: "Objeto impuesto" — si el concepto causa IVA o no
     *    (distinto de la tasa: un concepto puede ser "no objeto de
     *    impuesto" aunque el producto normalmente sí cause IVA).
     * "Tipo" (Traslado) y "Tipo Factor" (Tasa) de la misma tabla NO se
     * guardan aparte: en este negocio siempre son ese mismo valor fijo, así
     * que no hace falta una columna solo para repetir una constante.
     */
    public function up(): void
    {
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->string('clave_sat', 20)->nullable()->after('product_name');
            $table->string('identificacion', 100)->nullable()->after('clave_sat');
            $table->string('clave_unidad', 10)->nullable()->after('identificacion');
            $table->string('unidad', 50)->nullable()->after('clave_unidad');
            $table->decimal('discount', 10, 2)->default(0)->after('unit_cost');
            $table->boolean('is_tax_object')->default(true)->after('tax_rate');
            // Igual que sale_items.tax_amount: desglose informativo del IVA
            // ya reflejado en "subtotal" (que va neto de discount).
            $table->decimal('tax_amount', 10, 2)->default(0)->after('subtotal');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->dropColumn([
                'clave_sat', 'identificacion', 'clave_unidad', 'unidad',
                'discount', 'is_tax_object', 'tax_amount',
            ]);
        });
    }
};
