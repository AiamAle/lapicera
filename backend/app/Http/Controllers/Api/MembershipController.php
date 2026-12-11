<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\MembershipPlan;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Asignar, renovar y vigilar las membresías de los clientes (solo admin). */
class MembershipController extends Controller
{
    /** El periodo más reciente de cada cliente, lo que vence primero arriba. */
    public function index()
    {
        return Membership::query()
            ->with(['customer:id,name,customer_number', 'plan:id,name,discount_percent'])
            ->whereIn('id', Membership::query()->selectRaw('MAX(id)')->groupBy('customer_id'))
            ->orderBy('ends_on')
            ->get();
    }

    /**
     * Asignar y renovar son lo mismo: un periodo nuevo del plan. Si el
     * cliente todavía tiene uno vigente, el nuevo empieza al día siguiente
     * de que termine, así renovar antes de tiempo no le quita días.
     */
    public function store(Request $request)
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('business_id', $businessId)],
            'membership_plan_id' => [
                'required', 'integer',
                Rule::exists('membership_plans', 'id')->where('business_id', $businessId)->where('active', true),
            ],
            'payment_method' => ['required', 'in:efectivo,tarjeta,transferencia'],
        ]);

        $plan = MembershipPlan::findOrFail($data['membership_plan_id']);
        $current = Membership::where('customer_id', $data['customer_id'])->latest('ends_on')->first();
        $startsOn = $current && $current->ends_on->gte(today()) ? $current->ends_on->copy()->addDay() : today();

        $membership = Membership::create([
            'customer_id' => $data['customer_id'],
            'membership_plan_id' => $plan->id,
            'starts_on' => $startsOn,
            'ends_on' => $startsOn->copy()->addDays($plan->duration_days - 1),
            'price_paid' => $plan->price,
            'payment_method' => $data['payment_method'],
            'created_by' => $request->user()->id,
        ]);

        return response()->json($membership->load(['customer:id,name,customer_number', 'plan:id,name,discount_percent']), 201);
    }
}
