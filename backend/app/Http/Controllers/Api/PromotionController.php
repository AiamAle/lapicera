<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Promotion;
use App\Models\PushSubscription;
use App\Support\WebPush;
use Illuminate\Http\Request;

/**
 * Promociones (requerimiento B4, CU-09): el admin las escribe en «Mi negocio»,
 * les llegan como notificación a los clientes que activaron los avisos y se
 * quedan en el Inicio de la APP para los que no.
 */
class PromotionController extends Controller
{
    /** Las últimas promociones y a cuántos celulares llegaría una nueva. */
    public function index()
    {
        return response()->json([
            'subscribers' => PushSubscription::customers()->count(),
            'promotions' => Promotion::latest()->limit(10)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:60'],
            'body' => ['required', 'string', 'max:200'],
        ], [
            'title.required' => 'Escribe el título de la promoción.',
            'body.required' => 'Escribe el mensaje de la promoción.',
        ]);

        $promotion = Promotion::create($data + ['created_by' => $request->user()->id]);
        $promotion->update(['sent_count' => WebPush::send(PushSubscription::customers()->get(), $data['title'], $data['body'])]);

        return response()->json($promotion, 201);
    }
}
