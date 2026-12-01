<?php

namespace App\Services;

use App\Enums\EstadoContratacion;
use App\Models\Ciudad;
use App\Models\Genero;
use App\Models\Local;
use App\Models\Musico;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Comparativa entre locales de una ciudad, sobre las contrataciones REALIZADAS del rango:
 *   actividad = n de contrataciones
 *   ocupación = asistentes / capacidad × 100   (solo tocadas con asistencia registrada)
 *   llenos    = % de tocadas con ocupación ≥ 90 %
 *   pago      = Σ IN_k / n   (ingreso neto por evento, después de la comisión)
 *   género    = el del músico (género principal) o el de la banda que tocó
 */
class ReporteLocalesService
{
    public const MAX_COMPARAR = 5;

    /**
     * @param  Genero|null  $genero  Género a comparar entre locales (por defecto, el género principal del músico).
     */
    public function comparar(Ciudad $ciudad, Carbon $desde, Carbon $hasta, array $localIds = [], ?Musico $musico = null, ?Genero $genero = null): array
    {
        $genero ??= $musico?->generoPrincipal;
        $desde = $desde->copy()->startOfDay();
        $hasta = $hasta->copy()->endOfDay();
        $meses = collect(CarbonPeriod::create($desde->copy()->startOfMonth(), '1 month', $hasta->copy()->startOfMonth()))
            ->map(fn (Carbon $m) => $m->format('Y-m'))->all();

        $filas = $this->filas($ciudad, $desde, $hasta);
        $mias = $musico
            ? DB::table('repartos')->where('musico_id', $musico->id)->whereIn('contratacion_id', $filas->pluck('id'))->pluck('contratacion_id')->flip()
            : collect();
        $miGeneroId = $genero?->id;

        // Perfil musical del músico según sus últimas 20 tocadas (base del % de match).
        [$perfil, $nUltimas] = $musico ? ReporteMusicoService::perfilUltimasTocadas($musico, $hasta) : [collect(), 0];

        // Ranking de todos los locales activos de la ciudad (también los que no tuvieron tocadas), ordenado por match.
        $locales = Local::where('ciudad_id', $ciudad->id)->where('activo', true)->orderBy('nombre')->get();
        $ranking = $locales->map(fn (Local $l) => $this->indicadores($l, $filas->where('local_id', $l->id), $mias, $miGeneroId, $perfil))
            ->sortByDesc(fn ($l) => [$perfil->isNotEmpty() ? $l['match'] : 0, $l['n']])->values();

        // Recomendados: mayor match (≥ 50 %) donde todavía no ha tocado.
        $recomendados = $perfil->isEmpty() ? collect() : $ranking
            ->filter(fn ($l) => $l['afinidad'] > 0 && $l['match'] >= 50 && $l['mis_tocadas'] === 0)->take(3)->values();

        // Locales a comparar: los elegidos (de esta ciudad) o, por defecto, los 4 de mayor match si el género es el suyo,
        // o los 4 donde más se toca el género elegido si es otro.
        $esSuGenero = ! $musico || ! $genero || $genero->id === $musico->genero_principal_id;
        $elegidos = collect($localIds)->map(fn ($id) => (int) $id)->intersect($locales->pluck('id'))->take(self::MAX_COMPARAR)->values();
        if ($elegidos->isEmpty()) {
            $elegidos = ($esSuGenero ? $ranking : $ranking->sortByDesc(fn ($l) => [$l['genero_n'], $l['mi_genero'] ?? 0]))->take(4)->pluck('id')->values();
        }
        $comparados = $elegidos->map(fn ($id) => $ranking->firstWhere('id', $id))->filter()->values();

        // Series por mes (un dataset por local, siempre en el mismo orden → mismo color en todos los gráficos).
        $porMes = fn (string $metrica) => $comparados->map(fn ($l) => [
            'local' => $l['nombre'],
            'valores' => array_map(function ($mes) use ($filas, $l, $metrica) {
                $x = $filas->where('local_id', $l['id'])->where('mes', $mes);
                if ($metrica === 'n') {
                    return $x->count();
                }
                $x = $x->whereNotNull('ocupacion');

                return $x->count() ? round($x->avg('ocupacion'), 1) : null;
            }, $meses),
        ])->all();

        // Mezcla de géneros (top 5 de los locales comparados + "Otros").
        $enComparados = $filas->whereIn('local_id', $elegidos);
        $topGeneros = $enComparados->countBy('genero')->sortDesc()->keys()->take(5)->values();
        $mezcla = $topGeneros->concat(['Otros'])->map(fn ($g) => [
            'genero' => $g,
            'valores' => $comparados->map(function ($l) use ($enComparados, $g, $topGeneros) {
                $x = $enComparados->where('local_id', $l['id']);
                $n = $g === 'Otros' ? $x->reject(fn ($f) => $topGeneros->contains($f->genero))->count() : $x->where('genero', $g)->count();

                return $x->count() ? round($n / $x->count() * 100, 1) : 0;
            })->all(),
        ])->filter(fn ($s) => array_sum($s['valores']) > 0)->values()->all();

        return [
            'ciudad' => $ciudad,
            'genero' => $genero,
            'horarios' => $this->horarios($genero ? $filas->where('genero_id', $genero->id) : $filas, $genero),
            'meses' => $meses,
            'ranking' => $ranking,
            'perfil' => $perfil->map(fn ($p) => $p * 100),
            'ultimas' => $nUltimas,
            'recomendados' => $recomendados,
            'comparados' => $comparados,
            'elegidos' => $elegidos->all(),
            'contrataciones_mes' => $porMes('n'),
            'ocupacion_mes' => $porMes('ocupacion'),
            'mezcla' => $mezcla,
            'conclusion' => $this->conclusion($comparados, $musico, $recomendados, $perfil, $nUltimas, $genero),
        ];
    }

    private function filas(Ciudad $ciudad, Carbon $desde, Carbon $hasta): Collection
    {
        return DB::table('contrataciones as c')
            ->join('locales as l', 'l.id', '=', 'c.local_id')
            ->join('servicios as s', 's.id', '=', 'c.servicio_id')
            ->leftJoin('bandas as b', 'b.id', '=', 's.banda_id')
            ->leftJoin('musicos as m', 'm.id', '=', 's.musico_id')
            ->join('generos as g', 'g.id', '=', DB::raw('coalesce(b.genero_id, m.genero_principal_id)'))
            ->where('c.estado', EstadoContratacion::Realizada->value)
            ->where('l.ciudad_id', $ciudad->id)
            ->where('c.fecha_evento', '>=', $desde->toDateString())
            ->where('c.fecha_evento', '<', $hasta->copy()->addDay()->toDateString())
            ->select(['c.id', 'c.fecha_evento', 'c.hora_inicio', 'c.monto_total', 'c.comision', 'c.asistentes', 'l.id as local_id', 'l.capacidad', 'g.id as genero_id', 'g.nombre as genero'])
            ->get()
            ->map(function ($f) {
                $f->mes = substr($f->fecha_evento, 0, 7);
                $f->neto = (float) $f->monto_total - (float) $f->comision;
                $f->ocupacion = $f->asistentes !== null && $f->capacidad > 0 ? (int) $f->asistentes / (int) $f->capacidad * 100 : null;

                return $f;
            });
    }

    public const DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    public const FRANJAS = ['mediodia' => 'Mediodía (12–16 h)', 'tarde' => 'Tarde (16–19 h)', 'noche' => 'Noche (19–21 h)', 'tarde_noche' => 'Desde las 21 h'];

    public static function franja(string $hora): string
    {
        $h = (int) substr($hora, 0, 2);

        return match (true) {
            $h < 16 => 'mediodia',
            $h < 19 => 'tarde',
            $h < 21 => 'noche',
            default => 'tarde_noche',
        };
    }

    /**
     * (m) Mejor día y horario: para el género elegido, en los locales de la ciudad, agrupa las tocadas por
     * día de la semana × franja horaria y calcula su ocupación promedio (asistentes ÷ aforo), cantidad y pago.
     * Una celda se considera confiable con al menos 3 tocadas con asistencia.
     */
    private function horarios(Collection $delGenero, ?Genero $genero): array
    {
        $celda = function (Collection $x) {
            $conAforo = $x->whereNotNull('ocupacion');

            return [
                'n' => $x->count(),
                'ocupacion' => $conAforo->count() ? $conAforo->avg('ocupacion') : null,
                'pago' => $x->count() ? $x->avg('neto') : null,
                'confiable' => $conAforo->count() >= 3,
            ];
        };
        $agrupar = fn (Collection $filas) => $filas->map(function ($f) {
            $f->dia = Carbon::parse($f->fecha_evento)->dayOfWeekIso;
            $f->franja = self::franja($f->hora_inicio);

            return $f;
        });
        $delGenero = $agrupar($delGenero);

        $grid = [];
        $lista = collect();
        foreach (self::DIAS as $d => $nombreDia) {
            foreach (self::FRANJAS as $k => $nombreFranja) {
                $grid[$d][$k] = $celda($delGenero->where('dia', $d)->where('franja', $k));
                $lista->push(['dia' => $nombreDia, 'franja' => $nombreFranja] + $grid[$d][$k]);
            }
        }
        $porDia = collect(self::DIAS)->map(fn ($nombre, $d) => ['dia' => $nombre] + $celda($delGenero->where('dia', $d)))->values();

        $confiables = $lista->where('confiable', true);
        $mejores = $confiables->sortByDesc('ocupacion')->take(3)->values();
        $peor = $confiables->sortBy('ocupacion')->first();
        $nombre = $genero ? mb_strtolower($genero->nombre) : 'la música';

        if ($mejores->isEmpty()) {
            $conclusion = 'Todavía no hay suficientes tocadas de '.e($nombre).' con asistencia registrada para recomendar un día y horario.';
        } else {
            $m = $mejores->first();
            $conclusion = 'Para la '.e($nombre).', el mejor momento es el <b>'.mb_strtolower($m['dia']).' '.mb_strtolower($m['franja']).'</b>: los locales se llenan al '.pct($m['ocupacion'], 0)
                .' ('.$m['n'].' tocadas)';
            if ($peor && $peor['ocupacion'] < $m['ocupacion'] - 10) {
                $conclusion .= ', frente al '.pct($peor['ocupacion'], 0).' del '.mb_strtolower($peor['dia']).' '.mb_strtolower($peor['franja']);
            }
            $diaTop = $porDia->sortByDesc('n')->first();
            $conclusion .= '. El día con más contrataciones es el <b>'.mb_strtolower($diaTop['dia']).'</b> ('.$diaTop['n'].').';
        }

        return [
            'grid' => $grid,
            'por_dia' => $porDia,
            'mejores' => $mejores,
            'total' => $delGenero->count(),
            'conclusion' => $conclusion,
        ];
    }

    private function indicadores(Local $local, Collection $f, Collection $mias, ?int $miGeneroId, Collection $perfil): array
    {
        $conAsistencia = $f->whereNotNull('ocupacion');
        $mezcla = $f->countBy('genero')->sortDesc();
        $delGenero = $miGeneroId ? $f->where('genero_id', $miGeneroId) : collect();
        $match = ReporteMusicoService::calcularMatch($perfil, $f);

        return [
            'id' => $local->id,
            'nombre' => $local->nombre,
            'tipo' => $local->tipo,
            'capacidad' => $local->capacidad,
            'dueno_nombre' => $local->dueno_nombre,
            'dueno_telefono' => $local->dueno_telefono,
            'dueno_email' => $local->dueno_email,
            'match' => $perfil->isNotEmpty() ? $match['match'] : null,
            'afinidad' => $match['afinidad'],
            'exito' => $match['exito'],
            'n' => $f->count(),
            'ocupacion' => $conAsistencia->count() ? $conAsistencia->avg('ocupacion') : null,
            'asistentes' => $conAsistencia->count() ? $conAsistencia->avg('asistentes') : null,
            'llenos' => $conAsistencia->count() ? $conAsistencia->filter(fn ($x) => $x->ocupacion >= 90)->count() / $conAsistencia->count() * 100 : null,
            'pago' => $f->count() ? $f->avg('neto') : null,
            'genero_dominante' => $mezcla->keys()->first(),
            'generos' => $mezcla->count(),
            // Indicadores del género elegido en este local.
            'mi_genero' => $f->count() ? $delGenero->count() / $f->count() * 100 : null,
            'genero_n' => $delGenero->count(),
            'genero_ocupacion' => ($x = $delGenero->whereNotNull('ocupacion'))->count() ? $x->avg('ocupacion') : null,
            'genero_pago' => $delGenero->count() ? $delGenero->avg('neto') : null,
            'mis_tocadas' => $f->filter(fn ($x) => $mias->has($x->id))->count(),
        ];
    }

    private function conclusion(Collection $c, ?Musico $musico, Collection $recomendados, Collection $perfil, int $nUltimas, ?Genero $genero = null): string
    {
        // Conclusión del género elegido entre los locales comparados.
        $delGenero = '';
        if ($genero) {
            $nombre = e(mb_strtolower($genero->nombre));
            $conGenero = $c->where('genero_n', '>', 0);
            if ($conGenero->isEmpty()) {
                $delGenero = ' Ninguno de los locales comparados tuvo '.$nombre.' en el período.';
            } else {
                $mas = $conGenero->sortByDesc('genero_n')->first();
                $delGenero = ' Para la '.$nombre.', donde más se toca es <b>'.e($mas['nombre']).'</b> ('.$mas['genero_n'].' veces, '.pct($mas['mi_genero'], 0).' de su música)';
                $llena = $conGenero->whereNotNull('genero_ocupacion')->sortByDesc('genero_ocupacion')->first();
                if ($llena) {
                    $delGenero .= ($llena['id'] === $mas['id'] ? ' y también es donde más se llena' : ' y donde más se llena es <b>'.e($llena['nombre']).'</b>')
                        .' ('.pct($llena['genero_ocupacion'], 0).')';
                }
                $delGenero .= '.';
            }
        }
        $match = '';
        if ($recomendados->isNotEmpty()) {
            $r = $recomendados->first();
            $textoPerfil = $perfil->map(fn ($p, $g) => pct($p * 100, 0).' '.e(mb_strtolower($g)))->take(3)->join(', ', ' y ');
            $match = ' Según tus últimas '.$nUltimas.' tocadas ('.$textoPerfil.'), tu mejor match donde aún no has tocado es <b>'.e($r['nombre']).'</b> ('.$r['match'].' %)'
                .($r['dueno_nombre'] ? ': contacta a '.e($r['dueno_nombre']).' ('.e($r['dueno_telefono']).').' : '.');
        }

        $conDatos = $c->where('n', '>', 0);
        if ($conDatos->count() < 2) {
            return 'Elige al menos dos locales con contrataciones en el período para compararlos.'.$delGenero.$match;
        }

        $activo = $conDatos->sortByDesc('n')->first();
        $lleno = $conDatos->whereNotNull('ocupacion')->sortByDesc('ocupacion')->first();
        $paga = $conDatos->sortByDesc('pago')->first();

        $texto = '<b>'.e($activo['nombre']).'</b> es el más activo ('.$activo['n'].' contrataciones)';
        if ($lleno) {
            $texto .= ', <b>'.e($lleno['nombre']).'</b> es el que más se llena ('.pct($lleno['ocupacion'], 0).' de ocupación)';
        }
        $texto .= ' y <b>'.e($paga['nombre']).'</b> el que mejor paga ('.dinero($paga['pago'], 0).' por evento).';

        if ($musico && $c->whereNotNull('match')->isNotEmpty()) {
            $mejor = $c->sortByDesc('match')->first();
            $texto .= ' Entre los comparados, tu mayor match es <b>'.e($mejor['nombre']).'</b> ('.$mejor['match'].' %).';
        }

        return $texto.$delGenero.$match;
    }
}
