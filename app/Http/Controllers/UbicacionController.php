<?php

namespace App\Http\Controllers;

use App\Models\Ciudad;
use App\Models\Provincia;
use Illuminate\Http\JsonResponse;

/** Alimenta el dropdown dependiente: al elegir la provincia se cargan sus ciudades. */
class UbicacionController extends Controller
{
    public function ciudades(Provincia $provincia): JsonResponse
    {
        return response()->json(
            $provincia->ciudades()->get(['id', 'nombre'])
        );
    }

    /** Locales activos de una ciudad (dropdown dependiente Ciudad → Local en la solicitud de contratación). */
    public function locales(Ciudad $ciudad): JsonResponse
    {
        return response()->json(
            $ciudad->locales()->where('activo', true)->get(['id', 'nombre', 'tipo', 'direccion'])
        );
    }
}
