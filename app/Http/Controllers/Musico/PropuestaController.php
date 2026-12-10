<?php

namespace App\Http\Controllers\Musico;

use App\Http\Controllers\Controller;
use App\Models\Local;
use App\Models\PropuestaLocal;
use App\Models\TipoEvento;
use App\Services\Notificador;
use App\Services\PropuestaLocalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** El músico propone tocar en un local registrado. */
class PropuestaController extends Controller
{
    public function __construct(private PropuestaLocalService $propuestas, private Notificador $avisos)
    {
    }

    public function create(Request $request, Local $local): View
    {
        abort_unless($local->activo, 404);

        return view('musico.proponer', [
            'local' => $local->load('ciudad'),
            'servicios' => $this->propuestas->serviciosDe($request->user()->musico),
            'tiposEvento' => TipoEvento::orderBy('nombre')->get(),
        ]);
    }

    public function store(Request $request, Local $local): RedirectResponse
    {
        $datos = $request->validate([
            'servicio_id' => ['required', 'integer', 'exists:servicios,id'],
            'tipo_evento_id' => ['required', 'exists:tipos_evento,id'],
            'fecha_evento' => ['required', 'date', 'after_or_equal:today'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'horas' => ['required', 'numeric', 'min:0.5', 'max:12'],
            'mensaje' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'servicio_id' => 'servicio', 'tipo_evento_id' => 'tipo de evento', 'fecha_evento' => 'fecha', 'hora_inicio' => 'hora de inicio',
        ]);

        $propuesta = $this->propuestas->proponer($request->user()->musico, $local, $datos);
        $this->avisos->propuestaNueva($propuesta);

        return redirect()->route('musico.solicitudes.index', ['filtro' => 'propuestas'])
            ->with('ok', 'Propuesta enviada a '.$local->nombre.'. Te avisaremos aquí cuando el dueño responda.');
    }

    public function cancelar(Request $request, PropuestaLocal $propuesta): RedirectResponse
    {
        abort_unless($propuesta->musico_id === $request->user()->musico->id, 403);
        $this->propuestas->cancelar($propuesta);
        $this->avisos->propuestaRetirada($propuesta);

        return back()->with('ok', 'Propuesta retirada.');
    }
}
