<?php

namespace App\Http\Controllers\Local;

use App\Enums\EstadoContratacion as Estado;
use App\Http\Controllers\Controller;
use App\Models\PropuestaLocal;
use App\Services\Notificador;
use App\Services\PropuestaLocalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Panel del dueño del local: propuestas de músicos y eventos programados en su local. */
class PanelController extends Controller
{
    public function __construct(private PropuestaLocalService $propuestas, private Notificador $avisos)
    {
    }

    public function index(Request $request): View
    {
        $local = $request->user()->local->load('ciudad.provincia');

        $propuestas = $local->propuestas()
            ->with(['musico', 'servicio.banda', 'servicio.tipo', 'tipoEvento', 'contratacion'])
            ->orderByRaw("estado = 'pendiente' desc")->orderBy('fecha_evento')
            ->get();

        // Eventos en el local: los que contrató el dueño y los de otros clientes que eligieron este local.
        $eventos = $local->contrataciones()
            ->with(['servicio.musico', 'servicio.banda', 'tipoEvento', 'cliente'])
            ->whereIn('estado', [Estado::Solicitada->value, Estado::Aceptada->value, Estado::Confirmada->value])
            ->whereDate('fecha_evento', '>=', now()->toDateString())
            ->orderBy('fecha_evento')->orderBy('hora_inicio')
            ->get();

        return view('local.panel', [
            'local' => $local,
            'propuestas' => $propuestas,
            'pendientes' => $propuestas->where('estado', PropuestaLocal::PENDIENTE)->count(),
            'eventos' => $eventos,
            'realizados' => $local->contrataciones()->where('estado', Estado::Realizada->value)->count(),
        ]);
    }

    public function aceptar(Request $request, PropuestaLocal $propuesta): RedirectResponse
    {
        $this->soloDueno($request, $propuesta);
        $this->propuestas->aceptar($propuesta);
        $this->avisos->propuestaRespondida($propuesta->refresh());

        return redirect()->route('contrataciones.show', $propuesta->contratacion_id)
            ->with('ok', 'Propuesta aceptada: la contratación quedó aceptada y la agenda del músico bloqueada. Paga el anticipo para confirmarla.');
    }

    public function rechazar(Request $request, PropuestaLocal $propuesta): RedirectResponse
    {
        $this->soloDueno($request, $propuesta);
        $datos = $request->validate(['respuesta' => ['nullable', 'string', 'max:255']]);
        $this->propuestas->rechazar($propuesta, $datos['respuesta'] ?? null);
        $this->avisos->propuestaRespondida($propuesta);

        return back()->with('ok', 'Propuesta rechazada.');
    }

    private function soloDueno(Request $request, PropuestaLocal $propuesta): void
    {
        abort_unless($propuesta->local_id === $request->user()->local?->id, 403, 'Esta propuesta es para otro local.');
    }
}
