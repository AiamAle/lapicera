<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MembershipPlan;
use Illuminate\Http\Request;

/** Planes de membresía (pantalla «Membresías», solo admin). */
class MembershipPlanController extends Controller
{
    public function index()
    {
        return MembershipPlan::where('active', true)->orderBy('name')->get();
    }

    public function store(Request $request)
    {
        return response()->json(MembershipPlan::create($this->validated($request)), 201);
    }

    public function update(Request $request, MembershipPlan $membershipPlan)
    {
        $membershipPlan->update($this->validated($request));

        return $membershipPlan;
    }

    /** Se desactiva, no se borra: las membresías ya vendidas lo siguen usando. */
    public function destroy(MembershipPlan $membershipPlan)
    {
        $membershipPlan->update(['active' => false]);

        return response()->json(null, 204);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);
    }
}
