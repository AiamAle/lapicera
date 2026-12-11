<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    /**
     * Lista de categorías, opcionalmente filtrada por departamento:
     * GET /api/categories?department=consumibles
     * Esto es lo que alimenta la "ventana exclusiva" de dulces/calcetas.
     */
    public function index(Request $request)
    {
        return Category::query()
            ->when($request->query('department'), fn ($q, $dept) => $q->where('department', $dept))
            ->orderBy('name')
            ->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'department' => ['required', 'in:papeleria,consumibles,calceteria,textil,regalos'],
        ]);

        return response()->json(Category::create($data), 201);
    }

    public function update(Request $request, Category $category)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'department' => ['sometimes', 'required', 'in:papeleria,consumibles,calceteria,textil,regalos'],
        ]);

        $category->update($data);

        return $category;
    }

    public function destroy(Category $category)
    {
        if ($category->products()->exists()) {
            return response()->json([
                'message' => 'No se puede eliminar: hay productos en esta categoría.',
            ], 422);
        }

        $category->delete();

        return response()->json(null, 204);
    }
}
