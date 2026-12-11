<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PetaController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(LaporanController::filterRules());
        $query = Post::approved()->applyFilters($filters);

        return view('peta.index', [
            'markers' => Post::kecamatanMarkers($query),
            'total' => (clone $query)->count(),
            'withoutLocation' => (clone $query)->whereNull('kecamatan')->count(),
            'filters' => $filters,
        ]);
    }
}
