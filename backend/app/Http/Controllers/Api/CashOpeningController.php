<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashOpening;
use Illuminate\Http\Request;

class CashOpeningController extends Controller
{
    /**
     * ¿Ya se registró el fondo con el que se abrió la caja hoy? La
     * consulta el Shell al entrar (login o recargar la página) — si no hay
     * nada, le pide el monto a quien sea el primero en entrar ese día,
     * cajero o admin. null si nadie lo ha registrado todavía.
     *
     * `date` la manda el frontend (calculada con el reloj del navegador) y
     * es lo que se usa siempre que venga. Antes esto solo usaba now() del
     * servidor: si el reloj/zona horaria del servidor no coincidía
     * exactamente con el del navegador, "hoy" podía ser un día distinto
     * para cada lado y el modal buscaba (o creaba) el registro bajo la
     * fecha equivocada — mismo tipo de bug que el de toISOString() en el
     * frontend. now() queda solo como respaldo si algún día llega la
     * petición sin fecha.
     */
    public function today(Request $request)
    {
        $data = $request->validate(['date' => ['sometimes', 'date']]);
        $date = $data['date'] ?? now()->format('Y-m-d');

        $opening = CashOpening::with('creator:id,name')
            ->where('date', $date)
            ->first();

        return $opening ?? response()->json(null);
    }

    /**
     * Registra el fondo inicial del día — una sola vez por día (columna
     * `date` es unique). Si alguien más ya lo registró un segundo antes
     * (dos personas entrando casi al mismo tiempo), regresa el que ya
     * existe en vez de fallar con un error de duplicado. Ver today() sobre
     * por qué `date` la manda el frontend en vez de usar solo now().
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'opening_amount' => ['required', 'numeric', 'min:0'],
            'date' => ['sometimes', 'date'],
        ]);
        $date = $data['date'] ?? now()->format('Y-m-d');

        $opening = CashOpening::firstOrCreate(
            ['date' => $date],
            ['opening_amount' => $data['opening_amount'], 'created_by' => $request->user()->id],
        );

        return response()->json($opening->load('creator:id,name'), 201);
    }

    /**
     * Corrige el fondo inicial de un día (default hoy) — a diferencia de
     * store(), SÍ sobrescribe si ya existía. Admin-only a propósito
     * (ver routes/api.php): sirve tanto para arreglar un typo como para
     * limpiar un valor de prueba que se haya quedado registrado.
     */
    public function update(Request $request)
    {
        $data = $request->validate([
            'date' => ['sometimes', 'date'],
            'opening_amount' => ['required', 'numeric', 'min:0'],
        ]);
        $date = $data['date'] ?? now()->format('Y-m-d');

        $opening = CashOpening::updateOrCreate(
            ['date' => $date],
            ['opening_amount' => $data['opening_amount'], 'created_by' => $request->user()->id],
        );

        return response()->json($opening->load('creator:id,name'));
    }
}
