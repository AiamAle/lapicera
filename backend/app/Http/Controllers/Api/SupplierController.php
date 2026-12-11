<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    /**
     * Lista de proveedores — alimenta el selector "Proveedor" del formulario
     * de Productos. El módulo completo de compras/reportes por IVA (Fase 2)
     * se construye sobre esta misma tabla.
     */
    public function index()
    {
        return Supplier::orderBy('name')->get();
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        return response()->json(Supplier::create($data), 201);
    }

    public function update(Request $request, Supplier $supplier)
    {
        $data = $this->validated($request);
        $supplier->update($data);

        return $supplier;
    }

    public function destroy(Supplier $supplier)
    {
        // Ya NO se bloquea por productos ni por compras ligadas (a pedido):
        // en vez de obligar a ir a desligarlos uno por uno (o a borrar
        // ventas/compras), aquí se desligan solos (a null) y el proveedor
        // se borra. Ni los productos ni las compras se tocan ni se borran,
        // solo dejan de tener proveedor asignado.
        $supplier->products()->update(['supplier_id' => null]);
        $supplier->purchases()->update(['supplier_id' => null]);
        $supplier->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'email' => ['nullable', 'email', 'max:255'],
            // Clave de producto/servicio del catálogo SAT, para facturar —
            // texto libre, sin formato forzado (no todo proveedor factura).
            'clave_sat' => ['nullable', 'string', 'max:20'],
        ]);
    }
}
