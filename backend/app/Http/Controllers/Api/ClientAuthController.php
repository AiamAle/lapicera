<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\WebPush;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Cuenta del cliente en la APP de su papelería (requerimiento B1, CU-06):
 * crear cuenta, entrar con teléfono o correo y contraseña, y salir. El
 * token es de Sanctum igual que el del personal, pero solo abre las rutas
 * /client/* (ver EnsureAccountType).
 */
class ClientAuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'business_id' => ['required', 'integer', 'exists:businesses,id'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:6'],
        ], [
            'business_id.exists' => 'Este negocio no está disponible.',
            'email.email' => 'Revisa tu correo.',
            'password.min' => 'La contraseña debe tener al menos 6 caracteres.',
        ]);

        if (strlen(preg_replace('/\D/', '', $data['phone'])) < 10) {
            throw ValidationException::withMessages(['phone' => 'Escribe tu teléfono a 10 dígitos.']);
        }

        $email = isset($data['email']) ? mb_strtolower($data['email']) : null;
        $taken = Customer::withLogin($data['business_id'], $data['phone'])
            ->concat($email ? Customer::withLogin($data['business_id'], $email) : []);

        // Si ya lo dieron de alta en el mostrador no se le "adueña" la cuenta con
        // solo saber el teléfono: el negocio le pone contraseña en «Clientes».
        if ($taken->isNotEmpty()) {
            throw ValidationException::withMessages([
                'phone' => $taken->contains(fn (Customer $customer) => $customer->has_app)
                    ? 'Ya hay una cuenta con ese teléfono o correo. Inicia sesión.'
                    : 'Ese teléfono ya está registrado en la papelería. Pide en el mostrador que activen tu acceso a la APP.',
            ]);
        }

        $customer = Customer::enroll([
            'business_id' => $data['business_id'],
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $email,
            'password' => $data['password'],
        ]);

        return response()->json($this->session($customer), 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'business_id' => ['required', 'integer'],
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $customer = Customer::withLogin($data['business_id'], $data['login'])
            ->first(fn (Customer $customer) => $customer->has_app && Hash::check($data['password'], $customer->password));

        if (! $customer) {
            throw ValidationException::withMessages(['login' => 'Usuario o contraseña incorrectos.']);
        }

        if (! $customer->active) {
            throw ValidationException::withMessages(['login' => 'Tu cuenta está dada de baja en esta papelería.']);
        }

        return response()->json($this->session($customer));
    }

    public function logout(Request $request)
    {
        // Ese celular deja de recibir los avisos de esta cuenta (fase 6).
        if ($endpoint = $request->input('endpoint')) {
            $request->user()->pushSubscriptions()->where('endpoint', $endpoint)->delete();
        }

        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    /** La APP la pide al abrir para traer al día la marca del negocio. */
    public function me(Request $request)
    {
        return response()->json($this->profile($request->user()));
    }

    private function session(Customer $customer): array
    {
        return [
            'token' => $customer->createToken('cliente-'.$customer->id)->plainTextToken,
            'customer' => $this->profile($customer),
        ];
    }

    private function profile(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'customer_number' => $customer->customer_number,
            'phone' => $customer->phone,
            'email' => $customer->email,
            'business' => $customer->business->publicProfile(),
            // Llave pública VAPID para activar las notificaciones; null si el servidor no las tiene configuradas.
            'push_key' => WebPush::configured() ? config('services.webpush.public_key') : null,
        ];
    }
}
