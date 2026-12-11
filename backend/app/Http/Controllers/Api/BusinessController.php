<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Pantalla "Mi negocio" (solo admin): nombre, color, datos del ticket,
 * horarios y logo. Al guardar siempre es el negocio del usuario
 * autenticado, nunca uno que venga en el request. index/show/showLogo son
 * públicos y solo dan lo que el negocio muestra a sus clientes.
 */
class BusinessController extends Controller
{
    /** Catálogo público (requerimiento B1): en la APP del cliente se busca la papelería por nombre. */
    public function index(Request $request)
    {
        return Business::subscribed()
            ->when($request->query('search'), fn ($q, $search) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map->publicProfile();
    }

    /** Lo público de un negocio: con esto la APP del cliente se pinta con su nombre, logo y color. */
    public function show(Business $business)
    {
        abort_unless($business->subscriptionActive(), 404); // vencido: "este negocio no está disponible"

        return $business->publicProfile();
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'rfc' => ['nullable', 'string', 'max:13'],
            'opening_hours' => ['nullable', 'array', 'size:7'],
            'opening_hours.*.closed' => ['required', 'boolean'],
            'opening_hours.*.open' => ['required', 'date_format:H:i'],
            'opening_hours.*.close' => ['required', 'date_format:H:i'],
        ]);

        foreach ($data['opening_hours'] ?? [] as $i => $day) {
            // "HH:MM" en 24 h se compara bien como texto.
            if (! $day['closed'] && $day['close'] <= $day['open']) {
                throw ValidationException::withMessages([
                    "opening_hours.$i.close" => 'La hora de cierre debe ser después de la de apertura.',
                ]);
            }
        }

        $business = $request->user()->business;
        $business->update($data);

        return $business;
    }

    /** Sube o reemplaza el logo — mismo esquema que la foto de un producto. */
    public function logo(Request $request)
    {
        $request->validate([
            'logo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ]);

        $business = $request->user()->business;
        if ($business->logo_path) {
            Storage::disk('public')->delete($business->logo_path);
        }
        $business->update(['logo_path' => $request->file('logo')->store('logos', 'public')]);

        return $business;
    }

    /**
     * Pública a propósito, igual que ProductController::showPhoto(): un <img>
     * no manda el header Authorization, y el logo no es información sensible.
     */
    public function showLogo(Business $business)
    {
        if (! $business->logo_path || ! Storage::disk('public')->exists($business->logo_path)) {
            abort(404);
        }

        return Storage::disk('public')->response($business->logo_path);
    }
}
