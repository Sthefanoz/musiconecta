<?php

namespace App\Http\Controllers\Musico;

use App\Http\Controllers\Controller;
use App\Services\ReporteMusicoService;
use App\Support\Csv;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Panel de comparativas (Core). Por defecto: los últimos 12 meses completos. Se puede exportar a Excel (CSV) y PDF. */
class PanelController extends Controller
{
    /** Título de cada comparativa en el reporte PDF => clave del arreglo de datos. */
    private const SECCIONES = [
        'Ingresos por mes y servicio' => 'mesServicio',
        'Solista vs. banda' => 'formas',
        'Repertorio solicitado' => 'repertorio',
        'Ingresos por tipo de evento' => 'eventos',
        'Tú vs. tu género' => 'genero',
        'Dónde has tocado' => 'locales',
        'Éxito de las tocadas' => 'exito',
        'Tu precio vs. el mercado' => 'precios',
        'Temporada alta y baja' => 'temporada',
        'Tasa de aceptación' => 'tasa',
        'Clientes que repiten' => 'clientes',
        'Reputación' => 'reputacion',
        'Proyección de ingresos' => 'proyeccion',
        'Demanda no atendida y precio dinámico' => 'demanda',
        '¿Qué formación rinde más?' => 'formaciones',
        'Ingresos por día de la semana' => 'dias',
    ];

    public function index(Request $request, ReporteMusicoService $reporte): View
    {
        return view('musico.panel', $this->datos($request, $reporte));
    }

    /** Excel (CSV): una fila por contratación realizada del rango, con lo que recibió el músico. */
    public function csv(Request $request, ReporteMusicoService $reporte): StreamedResponse
    {
        [$desde, $hasta] = $this->rango($request);
        $r = $reporte->para($request->user()->musico, $desde, $hasta);

        $filas = $r->filas()->map(fn ($f) => [
            Carbon::parse($f->fecha_evento)->format('d/m/Y'),
            ReporteMusicoService::DIAS[Carbon::parse($f->fecha_evento)->dayOfWeekIso],
            $f->servicio, $f->tipo_evento, $f->banda ?? 'Solista', $f->horas,
            (float) $f->monto_total, (float) $f->comision, $f->porcentaje, $f->monto_neto,
        ]);

        return Csv::descargar('mis-ingresos-'.$desde->format('Y-m-d').'-a-'.$hasta->format('Y-m-d').'.csv', [
            'Fecha', 'Día', 'Servicio', 'Tipo de evento', 'Formación', 'Horas',
            'Monto total', 'Comisión', 'Mi porcentaje', 'Lo que recibí',
        ], $filas);
    }

    /** PDF: indicadores, tablas principales y la conclusión de cada comparativa. */
    public function pdf(Request $request, ReporteMusicoService $reporte): Response
    {
        $datos = $this->datos($request, $reporte);
        $datos['conclusiones'] = collect(self::SECCIONES)
            ->map(fn ($clave) => $datos[$clave]['conclusion'] ?? null)
            ->filter();

        return Pdf::setOption(['isFontSubsettingEnabled' => true])->loadView('pdf.panel-musico', $datos)->setPaper('a4')
            ->download('reporte-'.str($datos['musico']->nombre_artistico)->slug().'-'.$datos['hasta']->format('Y-m-d').'.pdf');
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function rango(Request $request): array
    {
        $datos = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        $hasta = isset($datos['hasta']) ? Carbon::parse($datos['hasta']) : now()->subMonthNoOverflow()->endOfMonth();
        $desde = isset($datos['desde']) ? Carbon::parse($datos['desde']) : $hasta->copy()->subMonthsNoOverflow(11)->startOfMonth();

        return [$desde, $hasta];
    }

    private function datos(Request $request, ReporteMusicoService $reporte): array
    {
        [$desde, $hasta] = $this->rango($request);
        $musico = $request->user()->musico->load('ciudad', 'generoPrincipal');
        $r = $reporte->para($musico, $desde, $hasta);

        return [
            'musico' => $musico,
            'desde' => $desde,
            'hasta' => $hasta,
            'kpi' => $r->indicadores(),
            'mesServicio' => $r->ingresosPorMesYServicio(),
            'formas' => $r->solistaVsBanda(),
            'repertorio' => $r->repertorioSolicitado(),
            'eventos' => $r->ingresosPorTipoEvento(),
            'genero' => $r->comparacionConSuGenero(),
            'locales' => $r->dondeTocar(),
            'exito' => $r->exitoTocadas(),
            'precios' => $r->precioMercado(),
            'temporada' => $r->temporada(),
            'tasa' => $r->tasaAceptacion(),
            'clientes' => $r->clientesRecurrentes(),
            'reputacion' => $r->reputacion(),
            'proyeccion' => $r->proyeccion(),
            'demanda' => $r->demandaNoAtendida(),
            'formaciones' => $r->formaciones(),
            'dias' => $r->ingresosPorDiaSemana(),
        ];
    }
}
