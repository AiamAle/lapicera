<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CustomerController extends Controller
{
    /**
     * Lista/búsqueda de clientes frecuentes (selector del Punto de Venta y
     * pantalla de Clientes). No incluye el saldo de cada uno aquí — eso se
     * calcula bajo demanda en balance() para no recorrer el historial
     * completo de ventas de todos los clientes solo para listarlos.
     */
    public function index(Request $request)
    {
        return Customer::query()
            ->where('active', true)
            ->when($request->query('search'), function ($q, $search) {
                $q->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_number', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->get()
            ->each->append('has_app');
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['enrolled_at'] ??= now()->toDateString();
        $this->ensureAppLogin($request, $data);

        return response()->json(Customer::enroll($data)->append('has_app'), 201);
    }

    public function update(Request $request, Customer $customer)
    {
        $data = $this->validated($request, isUpdate: true);
        $this->ensureAppLogin($request, $data + ['phone' => $customer->phone], $customer);
        $customer->update($data);

        return $customer->append('has_app');
    }

    /**
     * Con contraseña, el cliente entra a la APP con su teléfono: necesita uno,
     * y no puede ser el de otro cliente que ya tiene acceso.
     */
    private function ensureAppLogin(Request $request, array $data, ?Customer $customer = null): void
    {
        if (empty($data['password']) && ! $customer?->has_app) {
            return;
        }

        if (blank($data['phone'] ?? null)) {
            throw ValidationException::withMessages(['phone' => 'Para entrar a la APP el cliente necesita teléfono.']);
        }

        $taken = Customer::withLogin($request->user()->business_id, $data['phone'])
            ->contains(fn (Customer $other) => $other->has_app && $other->id !== $customer?->id);
        if ($taken) {
            throw ValidationException::withMessages(['phone' => 'Otro cliente con ese teléfono ya tiene acceso a la APP.']);
        }
    }

    /**
     * "Eliminar" un cliente lo desactiva — sus ventas pasadas lo siguen
     * referenciando para el histórico y el cálculo de acumulado.
     */
    public function destroy(Customer $customer)
    {
        $customer->update(['active' => false]);

        return response()->json(null, 204);
    }

    /**
     * Saldo de la promoción de cliente frecuente — lo que alimenta tanto el
     * selector del Punto de Venta como el reporte de la pantalla Clientes.
     */
    public function balance(Customer $customer)
    {
        return response()->json([
            'customer' => $customer,
            ...$customer->loyaltyBalance(),
            // El Punto de Venta aplica el descuento del plan a todo el carrito.
            'membership' => $customer->activeMembership(),
        ]);
    }

    private function validated(Request $request, bool $isUpdate = false): array
    {
        $req = $isUpdate ? 'sometimes' : 'required';

        $data = $request->validate([
            'name' => [$req, 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'enrolled_at' => ['sometimes', 'date'],
            'active' => ['sometimes', 'boolean'],
            // Contraseña de la APP del cliente: vacía deja la que ya tenía.
            'password' => ['sometimes', 'nullable', 'string', 'min:6'],
        ], [
            'password.min' => 'La contraseña debe tener al menos 6 caracteres.',
        ]);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        return $data;
    }
}
