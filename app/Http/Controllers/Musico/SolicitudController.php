<?php

namespace App\Http\Controllers\Musico;

use App\Enums\EstadoContratacion as Estado;
use App\Http\Controllers\Controller;
use App\Models\Contratacion;
use App\Services\ContratacionService;
use App\Services\Notificador;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Solicitudes y contrataciones del músico (como solista o con sus bandas). */
class SolicitudController extends Controller
{
    public function __construct(private ContratacionService $contrataciones, private Notificador $avisos)
    {
    }

    public function index(Request $request): View
    {
        $musico = $request->user()->musico;
        $filtro = $request->query('filtro', 'todas');

        // Propuestas que el músico envió a locales.
        $propuestas = $musico->propuestas()->with(['local.ciudad', 'servicio.banda', 'tipoEvento'])
            ->latest()->get();
        if ($filtro === 'propuestas') {
            return view('musico.solicitudes', [
                'contrataciones' => null, 'musico' => $musico, 'filtro' => $filtro, 'propuestas' => $propuestas,
                'conteoPendientes' => Contratacion::query()->deMusico($musico)->where('estado', Estado::Solicitada->value)->count(),
            ]);
        }

        $base = Contratacion::query()->deMusico($musico);
        $conteoPendientes = (clone $base)->where('estado', Estado::Solicitada->value)->count();

        $contrataciones = $base
            ->with(['cliente', 'servicio.tipo', 'servicio.musico', 'servicio.banda.integrantes', 'tipoEvento', 'local', 'repartos', 'pagos'])
            ->when($filtro === 'pendientes', fn ($q) => $q->where('estado', Estado::Solicitada->value))
            ->when($filtro === 'confirmadas', fn ($q) => $q->whereIn('estado', [Estado::Aceptada->value, Estado::Confirmada->value]))
            ->when($filtro === 'realizadas', fn ($q) => $q->where('estado', Estado::Realizada->value))
            ->orderByDesc('fecha_evento')->orderByDesc('hora_inicio')
            ->paginate(25)->withQueryString();

        return view('musico.solicitudes', compact('contrataciones', 'musico', 'filtro', 'conteoPendientes', 'propuestas'));
    }

    public function aceptar(Request $request, Contratacion $contratacion): RedirectResponse
    {
        $this->soloResponsable($request, $contratacion);
        $this->contrataciones->responder($contratacion, true);
        $this->avisos->solicitudRespondida($contratacion, true);

        return back()->with('ok', 'Solicitud aceptada. Se bloqueó la agenda y el cliente ya puede pagar el anticipo.');
    }

    public function rechazar(Request $request, Contratacion $contratacion): RedirectResponse
    {
        $this->soloResponsable($request, $contratacion);
        $this->contrataciones->responder($contratacion, false);
        $this->avisos->solicitudRespondida($contratacion, false);

        return back()->with('ok', 'Solicitud rechazada.');
    }

    public function realizada(Request $request, Contratacion $contratacion): RedirectResponse
    {
        $this->soloResponsable($request, $contratacion);
        // Validación en el servidor: la asistencia no puede ser negativa ni superar la capacidad del local.
        $capacidad = $contratacion->local?->capacidad;
        $datos = $request->validate([
            'asistentes' => array_filter([
                $contratacion->local_id ? 'required' : 'nullable',
                'integer', 'min:0',
                $capacidad ? 'max:'.$capacidad : null,
            ]),
        ], [
            'asistentes.required' => 'Indica cuántas personas asistieron.',
            'asistentes.max' => 'La asistencia no puede superar la capacidad del local (:max personas).',
        ]);

        $this->contrataciones->marcarRealizada($contratacion, isset($datos['asistentes']) ? (int) $datos['asistentes'] : null);
        $this->avisos->realizada($contratacion);

        return back()->with('ok', 'Contratación marcada como realizada. Se generó el reparto del pago.');
    }

    /** Solo el solista o el líder de la banda responde y marca como realizada. */
    private function soloResponsable(Request $request, Contratacion $contratacion): void
    {
        abort_unless($contratacion->esResponsable($request->user()->musico), 403, 'Solo el músico responsable (o el líder de la banda) puede hacerlo.');
    }
}
