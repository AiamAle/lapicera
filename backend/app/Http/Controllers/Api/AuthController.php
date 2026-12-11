<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\PushSubscription;
use App\Models\SubscriptionCode;
use App\Models\User;
use App\Support\WebPush;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Login por usuario (no email) + contraseña. Devuelve un token Bearer
     * que el frontend Angular guarda y manda en cada request como
     * "Authorization: Bearer {token}". No usamos sesiones/cookies aquí.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('username', $credentials['username'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'username' => 'Usuario o contraseña incorrectos.',
            ]);
        }

        if (! $user->active) {
            throw ValidationException::withMessages([
                'username' => 'Este usuario está dado de baja.',
            ]);
        }

        return response()->json($this->session($user));
    }

    /**
     * Registro público de un negocio nuevo (SaaS multi-tenant): crea el
     * negocio y a su dueño como admin, y entra de una vez. El usuario es
     * único en toda la plataforma, así el login sigue pidiendo solo
     * usuario + contraseña, sin código de negocio. Desde la fase 7 pide el
     * ID de suscripción que da el administrador de Lapicera al cobrar.
     */
    public function register(Request $request)
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'unique:users,username'],
            'password' => ['required', 'string', 'min:6'],
            'subscription_code' => ['required', 'string', 'max:20'],
        ], [
            'username.unique' => 'Ese usuario ya existe, elige otro.',
            'password.min' => 'La contraseña debe tener al menos 6 caracteres.',
            'subscription_code.required' => 'Escribe el ID de suscripción que te dio el administrador de Lapicera.',
        ]);

        $user = DB::transaction(function () use ($data) {
            // Se aparta el ID en un solo UPDATE: si dos negocios lo usan a la vez, solo uno lo gana.
            $code = strtoupper(trim($data['subscription_code']));
            $claimed = SubscriptionCode::where('code', $code)->whereNull('used_at')->update(['used_at' => now()]);
            if (! $claimed) {
                throw ValidationException::withMessages([
                    'subscription_code' => 'ID inválido. Pídele tu ID de suscripción al administrador de Lapicera.',
                ]);
            }

            $subscription = SubscriptionCode::where('code', $code)->firstOrFail();
            $business = Business::create([
                'name' => $data['business_name'],
                'paid_until' => today()->addMonthsNoOverflow($subscription->months),
            ]);
            $subscription->update(['business_id' => $business->id]);

            return User::create([
                'business_id' => $business->id,
                'name' => $data['name'],
                'username' => $data['username'],
                'password' => $data['password'],
                'role' => 'admin',
                'active' => true,
            ]);
        });

        return response()->json($this->session($user), 201);
    }

    private function session(User $user): array
    {
        return [
            'token' => $user->createToken('pos-'.$user->username)->plainTextToken,
            'user' => $this->profile($user),
        ];
    }

    public function logout(Request $request)
    {
        // Fase 8: ese celular deja de recibir los avisos de esta cuenta.
        if ($endpoint = $request->input('endpoint')) {
            $request->user()->pushSubscriptions()->where('endpoint', $endpoint)->delete();
        }

        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    /**
     * Fase 8: activar los avisos del negocio en este celular (dueño o empleado).
     * El administrador de Lapicera no tiene negocio, así que no recibe estos avisos.
     */
    public function subscribe(Request $request)
    {
        $user = $request->user();
        if (! $user->business_id) {
            throw ValidationException::withMessages(['endpoint' => 'Esta cuenta no recibe avisos de un negocio.']);
        }

        PushSubscription::register($request->validate(PushSubscription::RULES), $user->business_id, userId: $user->id);

        return response()->json(['message' => 'Avisos activados.'], 201);
    }

    /** La app la pide al entrar para traer el nombre, logo y color del negocio al día. */
    public function me(Request $request)
    {
        return response()->json($this->profile($request->user()));
    }

    private function profile(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'role' => $user->role,
            'business' => $user->business,
            // Fase 8: llave pública VAPID para activar los avisos; null si el servidor no las tiene configuradas.
            'push_key' => WebPush::configured() ? config('services.webpush.public_key') : null,
        ];
    }
}
