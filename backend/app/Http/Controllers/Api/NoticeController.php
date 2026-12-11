<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notice;
use App\Support\StaffNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NoticeController extends Controller
{
    /**
     * Más reciente primero, con el nombre de quién lo creó. El admin ve
     * todo (filtro opcional ?type=); un cajero solo ve los avisos que el
     * admin dejó para todos ("aviso_admin") — nunca las observaciones o
     * productos solicitados que reportaron otros cajeros.
     */
    public function index(Request $request)
    {
        return Notice::query()
            ->with('creator:id,name')
            ->when(! $request->user()->isAdmin(), fn ($q) => $q->where('type', 'aviso_admin'))
            ->when($request->query('type'), fn ($q, $type) => $q->where('type', $type))
            ->latest()
            ->get();
    }

    /**
     * Cualquier trabajador (cajero o admin) reporta una observación o un
     * artículo solicitado. Solo un admin puede dejar un "aviso_admin"
     * (broadcast para todos, ej. "limpiar el mostrador"). El autor se toma
     * del token, no del body.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:observacion,producto_solicitado,aviso_admin'],
            'message' => ['required', 'string', 'max:1000'],
        ]);

        if ($data['type'] === 'aviso_admin' && ! $request->user()->isAdmin()) {
            throw ValidationException::withMessages([
                'type' => 'Solo un administrador puede dejar un aviso para todos.',
            ]);
        }

        $user = $request->user();
        $data['created_by'] = $user->id;
        $notice = Notice::create($data)->load('creator:id,name');

        // Fase 8: lo que reporta un trabajador le llega al dueño en su celular.
        if (! $user->isAdmin()) {
            $label = $data['type'] === 'producto_solicitado' ? 'Producto solicitado' : 'Observación';
            StaffNotifier::send($user->business_id, "Aviso de {$user->name}", "{$label}: ".Str::limit($data['message'], 120), '/avisos');
        }

        return response()->json($notice, 201);
    }

    /**
     * El admin borra un aviso ya atendido — si no, la lista solo crece.
     */
    public function destroy(Notice $notice)
    {
        $notice->delete();

        return response()->json(null, 204);
    }
}
