<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    /**
     * Lista de trabajadores (pantalla "Trabajadores", solo admin). Incluye
     * inactivos también, para poder reactivarlos desde ahí.
     */
    public function index()
    {
        return User::orderBy('name')->get(['id', 'name', 'username', 'role', 'active']);
    }

    /** Empleados activos (solo id y nombre) para asignarles citas — lo usa cualquier trabajador, no solo admin. */
    public function staff()
    {
        return User::where('active', true)->orderBy('name')->get(['id', 'name']);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        // El cast 'password' => 'hashed' del modelo User hashea solo al
        // asignarse — aquí se manda la contraseña en texto plano, igual que
        // en UserSeeder. Si se hiciera Hash::make() aquí también, quedaría
        // hasheada dos veces y nadie podría iniciar sesión.
        return response()->json(User::create($data), 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user->id, isUpdate: true);
        $user->update($data);

        return $user;
    }

    /**
     * "Eliminar" un trabajador lo desactiva, igual que Productos — nunca se
     * borra de verdad porque sus ventas pasadas siguen referenciándolo.
     */
    public function destroy(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            throw ValidationException::withMessages([
                'user' => 'No puedes desactivar tu propio usuario.',
            ]);
        }

        $user->update(['active' => false]);

        return response()->json(null, 204);
    }

    private function validated(Request $request, ?int $userId = null, bool $isUpdate = false): array
    {
        $req = $isUpdate ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$req, 'string', 'max:255'],
            'username' => [$req, 'string', 'max:255', 'unique:users,username,'.$userId],
            'password' => [$isUpdate ? 'sometimes' : 'required', 'string', 'min:6'],
            'role' => [$req, 'in:admin,cajero'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }
}
