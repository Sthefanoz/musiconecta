<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EstadoContratacion;
use App\Http\Controllers\Controller;
use App\Models\Ciudad;
use App\Models\Contratacion;
use App\Models\Provincia;
use App\Support\Csv;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Listado de todas las contrataciones para el administrador: búsqueda, filtros (estado, Provincia → Ciudad,
 * rango de fechas), orden y paginación. Los mismos filtros se aplican al exportar a Excel (CSV) y a PDF.
 */
class ContratacionController extends Controller
{
    public const ORDENES = [
        'reciente' => 'Fecha del evento (más reciente)',
        'antigua' => 'Fecha del evento (más antigua)',
        'monto_desc' => 'Monto (mayor a menor)',
        'monto_asc' => 'Monto (menor a mayor)',
    ];

    /** Máximo de filas en el PDF (el CSV no tiene límite). */
    public const LIMITE_PDF = 300;

    public function index(Request $request): View
    {
        $filtros = $this->filtros($request);
        $consulta = $this->consulta($filtros);

        return view('admin.contrataciones.index', [
            'contrataciones' => (clone $consulta)->paginate(20)->withQueryString(),
            'resumen' => $this->resumen($consulta),
            'filtros' => $filtros,
            'provincias' => Provincia::with('ciudades')->orderBy('nombre')->get(),
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $consulta = $this->consulta($this->filtros($request));

        $filas = (function () use ($consulta) {
            foreach ($consulta->lazy(200) as $c) {
                yield [
                    $c->id, $c->fecha_evento->format('d/m/Y'), $c->hora_inicio, $c->estado->label(),
                    $c->cliente->name, $c->cliente->email, $c->servicio->proveedorNombre(), $c->servicio->nombre,
                    $c->tipoEvento->nombre, $c->ciudad->nombre, $c->ciudad->provincia->nombre, $c->local?->nombre ?? '',
                    (float) $c->horas, (float) $c->monto_total, (float) $c->comision, $c->ingresoNeto(),
                ];
            }
        })();

        return Csv::descargar('contrataciones-'.now()->format('Y-m-d').'.csv', [
            'ID', 'Fecha', 'Hora', 'Estado', 'Cliente', 'Correo del cliente', 'Músico / banda', 'Servicio',
            'Tipo de evento', 'Ciudad', 'Provincia', 'Local', 'Horas', 'Monto total', 'Comisión', 'Neto para músicos',
        ], $filas);
    }

    public function pdf(Request $request): Response
    {
        ini_set('memory_limit', '256M');   // dompdf usa bastante memoria con tablas largas
        $filtros = $this->filtros($request);
        $consulta = $this->consulta($filtros);

        return Pdf::setOption(['isFontSubsettingEnabled' => true])->loadView('pdf.contrataciones', [
            'contrataciones' => (clone $consulta)->limit(self::LIMITE_PDF)->get(),
            'resumen' => $this->resumen($consulta),
            'descripcion' => $this->describir($filtros),
        ])->setPaper('a4', 'landscape')->download('contrataciones-'.now()->format('Y-m-d').'.pdf');
    }

    /** Valida los filtros en el servidor (lo que llega en la URL también se valida). */
    private function filtros(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'estado' => ['nullable', Rule::enum(EstadoContratacion::class)],
            'provincia_id' => ['nullable', 'integer', 'exists:provincias,id'],
            'ciudad_id' => ['nullable', 'integer', Rule::exists('ciudades', 'id')->where('provincia_id', $request->input('provincia_id'))],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'orden' => ['nullable', Rule::in(array_keys(self::ORDENES))],
        ], [
            'ciudad_id.exists' => 'La ciudad no pertenece a la provincia elegida.',
            'hasta.after_or_equal' => 'La fecha "hasta" debe ser igual o posterior a "desde".',
        ]);
    }

    private function consulta(array $f): Builder
    {
        $q = $f['q'] ?? null;

        $consulta = Contratacion::query()
            ->with(['cliente', 'servicio.musico', 'servicio.banda', 'tipoEvento', 'ciudad.provincia', 'local'])
            ->when($q, fn ($c) => $c->where(fn ($w) => $w
                ->whereHas('cliente', fn ($u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
                ->orWhereHas('servicio', fn ($s) => $s->where('nombre', 'like', "%{$q}%")
                    ->orWhereHas('musico', fn ($m) => $m->where('nombre_artistico', 'like', "%{$q}%"))
                    ->orWhereHas('banda', fn ($b) => $b->where('nombre', 'like', "%{$q}%")))))
            ->when($f['estado'] ?? null, fn ($c, $v) => $c->where('estado', $v))
            ->when($f['ciudad_id'] ?? null, fn ($c, $v) => $c->where('ciudad_id', $v),
                fn ($c) => $c->when($f['provincia_id'] ?? null, fn ($c2, $v) => $c2->whereHas('ciudad', fn ($ci) => $ci->where('provincia_id', $v))))
            ->when($f['desde'] ?? null, fn ($c, $v) => $c->whereDate('fecha_evento', '>=', $v))
            ->when($f['hasta'] ?? null, fn ($c, $v) => $c->whereDate('fecha_evento', '<=', $v));

        return match ($f['orden'] ?? 'reciente') {
            'antigua' => $consulta->orderBy('fecha_evento')->orderBy('id'),
            'monto_desc' => $consulta->orderByDesc('monto_total')->orderByDesc('id'),
            'monto_asc' => $consulta->orderBy('monto_total')->orderBy('id'),
            default => $consulta->orderByDesc('fecha_evento')->orderByDesc('id'),
        };
    }

    /** Totales del conjunto filtrado (no solo de la página visible). */
    private function resumen(Builder $consulta): array
    {
        $base = (clone $consulta)->reorder()->toBase();
        $tot = (clone $base)->selectRaw('count(*) as n, coalesce(sum(monto_total), 0) as monto, coalesce(sum(comision), 0) as comision')->first();
        $porEstado = (clone $base)->selectRaw('estado, count(*) as n')->groupBy('estado')->pluck('n', 'estado');

        return [
            'cantidad' => (int) $tot->n,
            'monto' => (float) $tot->monto,
            'comision' => (float) $tot->comision,
            'neto' => (float) $tot->monto - (float) $tot->comision,
            'por_estado' => collect(EstadoContratacion::cases())
                ->mapWithKeys(fn ($e) => [$e->label() => (int) ($porEstado[$e->value] ?? 0)])->filter(),
        ];
    }

    /** Texto con los filtros aplicados, para el encabezado del PDF. */
    private function describir(array $f): string
    {
        $partes = [];
        if (! empty($f['q'])) {
            $partes[] = 'búsqueda "'.$f['q'].'"';
        }
        if (! empty($f['estado'])) {
            $partes[] = 'estado '.mb_strtolower(EstadoContratacion::from($f['estado'])->label());
        }
        if (! empty($f['ciudad_id'])) {
            $partes[] = 'ciudad '.Ciudad::find($f['ciudad_id'])->nombre;
        } elseif (! empty($f['provincia_id'])) {
            $partes[] = 'provincia '.Provincia::find($f['provincia_id'])->nombre;
        }
        if (! empty($f['desde']) || ! empty($f['hasta'])) {
            $partes[] = 'fechas '.(! empty($f['desde']) ? date('d/m/Y', strtotime($f['desde'])) : '…')
                .' a '.(! empty($f['hasta']) ? date('d/m/Y', strtotime($f['hasta'])) : '…');
        }

        return $partes ? 'Filtros: '.implode(' · ', $partes).'.' : 'Sin filtros: todas las contrataciones.';
    }
}
