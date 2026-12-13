<?php

namespace App\Http\Controllers\Musico;

use App\Http\Controllers\Controller;
use App\Models\Instrumento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Módulo "Mis instrumentos": el músico registra qué instrumentos toca, su nivel y sus años de experiencia. */
class InstrumentoController extends Controller
{
    public function index(Request $request): View
    {
        return view('musico.instrumentos', [
            'instrumentos' => $request->user()->musico->instrumentos,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $musico = $request->user()->musico;
        $request->merge(['nombre' => mb_convert_case(trim((string) $request->input('nombre')), MB_CASE_TITLE)]);

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:2', 'max:60',
                Rule::unique('instrumentos')->where('musico_id', $musico->id)],
            'nivel' => ['required', Rule::in(array_keys(Instrumento::NIVELES))],
            'anios' => ['required', 'integer', 'min:0', 'max:80'],
        ], [
            'nombre.unique' => 'Ya registraste ese instrumento.',
        ]);

        $musico->instrumentos()->create($datos);

        return back()->with('ok', 'Instrumento agregado.');
    }

    public function destroy(Request $request, Instrumento $instrumento): RedirectResponse
    {
        abort_unless($instrumento->musico_id === $request->user()->musico->id, 403);
        $instrumento->delete();

        return back()->with('ok', 'Instrumento eliminado.');
    }
}
