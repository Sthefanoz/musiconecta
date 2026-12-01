<?php

namespace App\Http\Controllers\Musico;

use App\Http\Controllers\Controller;
use App\Models\Ciudad;
use App\Models\Genero;
use App\Services\ReporteLocalesService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Comparativa entre locales: elige una ciudad y hasta 5 locales para compararlos lado a lado. */
class LocalesController extends Controller
{
    public function index(Request $request, ReporteLocalesService $reporte): View
    {
        $datos = $request->validate([
            'ciudad_id' => ['nullable', 'integer', 'exists:ciudades,id'],
            'genero_id' => ['nullable', 'integer', 'exists:generos,id'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'locales' => ['nullable', 'array', 'max:'.ReporteLocalesService::MAX_COMPARAR],
            'locales.*' => ['integer'],
        ], ['locales.max' => 'Puedes comparar hasta :max locales a la vez.']);

        $musico = $request->user()->musico->load('ciudad', 'generoPrincipal');
        $ciudad = isset($datos['ciudad_id']) ? Ciudad::findOrFail($datos['ciudad_id']) : $musico->ciudad;
        $hasta = isset($datos['hasta']) ? Carbon::parse($datos['hasta']) : now()->subMonthNoOverflow()->endOfMonth();
        $desde = isset($datos['desde']) ? Carbon::parse($datos['desde']) : $hasta->copy()->subMonthsNoOverflow(11)->startOfMonth();

        $genero = isset($datos['genero_id']) ? Genero::find($datos['genero_id']) : $musico->generoPrincipal;

        return view('musico.locales', [
            'r' => $reporte->comparar($ciudad, $desde, $hasta, $datos['locales'] ?? [], $musico, $genero),
            'musico' => $musico,
            'generos' => Genero::orderBy('nombre')->get(),
            'desde' => $desde,
            'hasta' => $hasta,
        ]);
    }
}
