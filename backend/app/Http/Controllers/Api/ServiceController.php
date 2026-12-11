<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Http\Request;

/** Catálogo de servicios del negocio: cualquiera lo lee, solo admin lo administra. */
class ServiceController extends Controller
{
    public function index()
    {
        return Service::where('active', true)->orderBy('name')->get();
    }

    public function store(Request $request)
    {
        return response()->json(Service::create($this->validated($request)), 201);
    }

    public function update(Request $request, Service $service)
    {
        $service->update($this->validated($request));

        return $service;
    }

    /** Se desactiva en vez de borrarse, igual que Productos: las citas que ya lo usan lo siguen necesitando. */
    public function destroy(Service $service)
    {
        $service->update(['active' => false]);

        return response()->json(null, 204);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:600'],
        ]);
    }
}
