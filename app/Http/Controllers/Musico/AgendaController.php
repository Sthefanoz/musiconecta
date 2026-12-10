<?php

namespace App\Http\Controllers\Musico;

use App\Http\Controllers\Controller;
use App\Models\BloqueoAgenda;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Agenda: bloqueos manuales + bloqueos automáticos generados por contrataciones aceptadas/confirmadas. */
class AgendaController extends Controller
{
    public function index(Request $request): View
    {
        $bloqueos = $request->user()->musico->bloqueos()
            ->with('contratacion.servicio')
            ->where('fin', '>=', now()->startOfDay())
            ->orderBy('inicio')
            ->get();

        return view('musico.agenda', compact('bloqueos'));
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'fecha_inicio' => ['required', 'date', 'after_or_equal:today'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'todo_el_dia' => ['nullable', 'boolean'],
            'hora_inicio' => ['nullable', 'required_unless:todo_el_dia,1', 'date_format:H:i'],
            'hora_fin' => ['nullable', 'required_unless:todo_el_dia,1', 'date_format:H:i'],
            'motivo' => ['nullable', 'string', 'max:150'],
        ], [
            'fecha_fin.after_or_equal' => 'La fecha "hasta" no puede ser anterior a la fecha "desde".',
        ], ['fecha_inicio' => 'fecha desde', 'fecha_fin' => 'fecha hasta']);

        // Un rango de días: si no se indica "hasta", se bloquea un solo día.
        $desde = $datos['fecha_inicio'];
        $hasta = $datos['fecha_fin'] ?? $desde;

        if ($request->boolean('todo_el_dia')) {
            $inicio = Carbon::parse($desde)->startOfDay();
            $fin = Carbon::parse($hasta)->endOfDay();
        } else {
            $inicio = Carbon::parse($desde.' '.$datos['hora_inicio']);
            $fin = Carbon::parse($hasta.' '.$datos['hora_fin']);
            if ($fin->lte($inicio)) {
                throw ValidationException::withMessages(['hora_fin' => 'El fin del bloqueo debe ser posterior al inicio.']);
            }
        }

        $request->user()->musico->bloqueos()->create([
            'inicio' => $inicio,
            'fin' => $fin,
            'motivo' => ($datos['motivo'] ?? null) ?: 'No disponible',
        ]);

        return back()->with('ok', 'Horario bloqueado.');
    }

    public function destroy(Request $request, BloqueoAgenda $bloqueo): RedirectResponse
    {
        abort_unless($bloqueo->musico_id === $request->user()->musico->id, 403);
        if ($bloqueo->contratacion_id) {
            return back()->with('error', 'Este bloqueo pertenece a una contratación; no se puede quitar manualmente.');
        }

        $bloqueo->delete();

        return back()->with('ok', 'Bloqueo eliminado.');
    }
}
