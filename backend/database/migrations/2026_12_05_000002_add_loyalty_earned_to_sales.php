<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Saldo de cliente frecuente al instante (antes: 2% al cerrar cada periodo
 * de 6 meses). Cada venta guarda lo que ganó el cliente: la mitad del
 * descuento de la membresía que tenía vigente ese día (plan del 10% → 5%
 * de la compra). Sin membresía no gana.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('loyalty_earned', 10, 2)->default(0);
        });

        // Las ventas que ya existían ganan con la misma regla, según la membresía de ese día.
        DB::table('sales')->whereNotNull('customer_id')->where('status', 'completada')->orderBy('id')
            ->each(function (object $sale) {
                $day = substr((string) $sale->created_at, 0, 10);
                $percent = DB::table('memberships')
                    ->join('membership_plans', 'membership_plans.id', '=', 'memberships.membership_plan_id')
                    ->where('memberships.customer_id', $sale->customer_id)
                    ->whereDate('memberships.starts_on', '<=', $day)
                    ->whereDate('memberships.ends_on', '>=', $day)
                    ->orderByDesc('memberships.ends_on')
                    ->value('membership_plans.discount_percent');

                if ($percent > 0) {
                    DB::table('sales')->where('id', $sale->id)
                        ->update(['loyalty_earned' => round($sale->total * $percent / 200, 2)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('loyalty_earned');
        });
    }
};
