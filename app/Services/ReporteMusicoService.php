<?php

namespace App\Services;

use App\Enums\EstadoContratacion;
use App\Models\Contratacion;
use App\Models\Local;
use App\Models\Musico;
use App\Models\Servicio;
use App\Models\SolicitudPerdida;
use Illuminate\Support\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Comparativas del Core. Todas se calculan sobre las contrataciones REALIZADAS dentro del rango
 * (se excluyen solicitadas, aceptadas, confirmadas, rechazadas y canceladas) y sobre la parte del
 * músico, es decir, el monto_neto de su registro de reparto (IN_k para un solista, IN_k·q_i/100 en banda).
 */
class ReporteMusicoService
{
    private Musico $musico;

    private Carbon $desde;

    private Carbon $hasta;

    private ?Collection $filas = null;

    public const DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    public function para(Musico $musico, Carbon $desde, Carbon $hasta): static
    {
        $clon = clone $this;
        $clon->musico = $musico;
        $clon->desde = $desde->copy()->startOfDay();
        $clon->hasta = $hasta->copy()->endOfDay();
        $clon->filas = null;

        return $clon;
    }

    /** Meses del rango en formato Y-m. */
    public function meses(): array
    {
        return collect(CarbonPeriod::create($this->desde->copy()->startOfMonth(), '1 month', $this->hasta->copy()->startOfMonth()))
            ->map(fn (Carbon $m) => $m->format('Y-m'))
            ->all();
    }

    /**
     * (a) Filtrado + (b) reparto: una fila por contratación realizada del músico con su parte.
     */
    public function filas(): Collection
    {
        return $this->filas ??= $this->consultaBase()
            ->where('r.musico_id', $this->musico->id)
            ->select([
                'c.id', 'c.fecha_evento', 'c.horas', 'c.monto_total', 'c.comision',
                'r.monto_neto', 'r.porcentaje', 's.banda_id',
                'ts.nombre as servicio', 'te.nombre as tipo_evento', 'b.nombre as banda',
            ])
            ->orderBy('c.fecha_evento')
            ->get()
            ->map(function ($f) {
                $f->monto_neto = (float) $f->monto_neto;
                $f->horas = (float) $f->horas;
                $f->porcentaje = (float) $f->porcentaje;
                $f->mes = substr($f->fecha_evento, 0, 7);

                return $f;
            });
    }

    private function consultaBase()
    {
        return DB::table('repartos as r')
            ->join('contrataciones as c', 'c.id', '=', 'r.contratacion_id')
            ->join('servicios as s', 's.id', '=', 'c.servicio_id')
            ->join('tipos_servicio as ts', 'ts.id', '=', 's.tipo_servicio_id')
            ->join('tipos_evento as te', 'te.id', '=', 'c.tipo_evento_id')
            ->leftJoin('bandas as b', 'b.id', '=', 's.banda_id')
            ->where('c.estado', EstadoContratacion::Realizada->value)
            ->where('c.fecha_evento', '>=', $this->desde->toDateString())
            ->where('c.fecha_evento', '<', $this->hasta->copy()->addDay()->toDateString());
    }

    /** Indicadores del encabezado (mes = último mes del rango). */
    public function indicadores(): array
    {
        $meses = $this->meses();
        $actual = end($meses);
        $anterior = Carbon::createFromFormat('Y-m-d', $actual.'-01')->subMonth()->format('Y-m');

        $filas = $this->filas();
        $iActual = $filas->where('mes', $actual)->sum('monto_neto');
        // El mes anterior puede caer fuera del rango, por eso se consulta aparte.
        $iAnterior = (float) DB::table('repartos as r')
            ->join('contrataciones as c', 'c.id', '=', 'r.contratacion_id')
            ->where('r.musico_id', $this->musico->id)
            ->where('c.estado', EstadoContratacion::Realizada->value)
            ->where('c.fecha_evento', '>=', $anterior.'-01')
            ->where('c.fecha_evento', '<', $actual.'-01')
            ->sum('r.monto_neto');

        return [
            'mes' => $actual,
            'ingreso_mes' => $iActual,
            // Variación = (I_m − I_{m−1}) / I_{m−1} × 100
            'variacion' => $iAnterior > 0 ? ($iActual - $iAnterior) / $iAnterior * 100 : null,
            'contrataciones_mes' => $filas->where('mes', $actual)->count(),
            'calificacion' => $this->musico->calificacionPromedio(),
            'resenas' => $this->musico->cantidadResenas(),
        ];
    }

    /** (c) Ingresos y contrataciones por mes y por tipo de servicio. */
    public function ingresosPorMesYServicio(): array
    {
        $meses = $this->meses();
        $filas = $this->filas();
        $servicios = $filas->pluck('servicio')->unique()->sort()->values();

        $series = $servicios->map(fn ($srv) => [
            'servicio' => $srv,
            'valores' => array_map(fn ($m) => round($filas->where('mes', $m)->where('servicio', $srv)->sum('monto_neto'), 2), $meses),
        ])->all();

        $totalesMes = collect($meses)->mapWithKeys(fn ($m) => [$m => round($filas->where('mes', $m)->sum('monto_neto'), 2)]);
        $total = $filas->sum('monto_neto');

        $porServicio = $filas->groupBy('servicio')->map(fn ($g, $srv) => [
            'servicio' => $srv,
            'cantidad' => $g->count(),
            'ingreso' => $g->sum('monto_neto'),
            'promedio' => $g->avg('monto_neto'),
            'participacion' => $total > 0 ? $g->sum('monto_neto') / $total * 100 : 0,
        ])->sortByDesc('cantidad')->values();

        // Conclusiones
        $conclusion = 'No hay contrataciones realizadas en el rango seleccionado.';
        $conclusionServicios = null;
        if ($filas->isNotEmpty()) {
            $mejorMes = $totalesMes->sortDesc()->keys()->first();
            $top = $porServicio->sortByDesc('ingreso')->first();
            $conclusion = 'El mejor mes fue <b>'.mes_corto($mejorMes).'</b> con '.dinero($totalesMes[$mejorMes]).'. '
                .'El servicio que más ingresos genera es <b>'.e($top['servicio']).'</b> ('.pct($top['participacion'], 0).' del total).';

            $masFrecuente = $porServicio->first();
            $mejorPromedio = $porServicio->sortByDesc('promedio')->first();
            $conclusionServicios = $masFrecuente['servicio'] === $mejorPromedio['servicio']
                ? '<b>'.e($masFrecuente['servicio']).'</b> es lo que más te contratan ('.$masFrecuente['cantidad'].' veces) y también lo que más deja por evento ('.dinero($masFrecuente['promedio']).').'
                : '<b>'.e($masFrecuente['servicio']).'</b> es lo que más te contratan ('.$masFrecuente['cantidad'].' veces), pero deja '
                    .dinero($masFrecuente['promedio']).' por evento frente a '.dinero($mejorPromedio['promedio']).' de <b>'.e(mb_strtolower($mejorPromedio['servicio'])).'</b>.';
        }

        return compact('meses', 'series', 'totalesMes', 'porServicio', 'conclusion', 'conclusionServicios');
    }

    /**
     * (d) Solista vs. banda, por forma de trabajo f:
     *   total_f = Σ IN_k (parte del músico), n_f, P_f = total_f / n_f, H_f = total_f / Σ horas_k
     */
    public function solistaVsBanda(): array
    {
        $meses = $this->meses();
        $filas = $this->filas();

        $bandas = $this->musico->bandas()->withCount('integrantes')->get()->keyBy('id');

        $formas = $filas->groupBy(fn ($f) => $f->banda_id ? 'banda:'.$f->banda_id : 'solista')
            ->map(function (Collection $g, string $clave) use ($meses, $bandas) {
                $esSolista = $clave === 'solista';
                $banda = $esSolista ? null : $bandas->get($g->first()->banda_id);
                $total = $g->sum('monto_neto');
                $horas = $g->sum('horas');
                $servicios = $g->pluck('servicio')->unique()->values();

                return [
                    'clave' => $clave,
                    'nombre' => $esSolista ? 'Como solista' : 'Con '.$g->first()->banda,
                    'detalle' => $esSolista
                        ? $servicios->map(fn ($s) => mb_strtolower($s))->join(', ', ' y ')
                        : ($banda ? $banda->integrantes_count.' integrantes · ' : '').'tu parte '.pct($banda?->pivot->porcentaje_pago ?? $g->last()->porcentaje, 0),
                    'total' => $total,
                    'n' => $g->count(),
                    'promedio' => $g->count() ? $total / $g->count() : 0,
                    'por_hora' => $horas > 0 ? $total / $horas : 0,
                    'porcentaje' => $esSolista ? 100 : (float) $g->last()->porcentaje,
                    'valores' => array_map(fn ($m) => round($g->where('mes', $m)->sum('monto_neto'), 2), $meses),
                ];
            })
            ->sortBy(fn ($f) => $f['clave'] === 'solista' ? '0' : '1'.$f['nombre'])
            ->values();

        $conclusion = 'No hay contrataciones realizadas en el rango seleccionado.';
        if ($formas->count() === 1) {
            $f = $formas->first();
            $conclusion = 'En este período solo trabajaste <b>'.e(lcfirst($f['nombre'])).'</b>: '.$f['n'].' contrataciones, '.dinero($f['por_hora']).' por hora.';
        } elseif ($formas->count() > 1) {
            $masVeces = $formas->sortByDesc('n')->first();
            $mejorHora = $formas->sortByDesc('por_hora')->first();
            if ($masVeces['clave'] === $mejorHora['clave']) {
                $conclusion = '<b>'.e($masVeces['nombre']).'</b> es donde más trabajas ('.$masVeces['n'].' contrataciones) y también donde más ganas por hora ('.dinero($mejorHora['por_hora']).').';
            } else {
                $veces = $masVeces['por_hora'] > 0 ? $mejorHora['por_hora'] / $masVeces['por_hora'] : 0;
                $conclusion = e($masVeces['nombre']).' trabajas más veces ('.$masVeces['n'].' contrataciones), pero <b>'.e(lcfirst($mejorHora['nombre'])).'</b> ganas '
                    .dinero($mejorHora['por_hora']).' por hora, '.number_format($veces, 1, ',', '.').' veces más'
                    .($mejorHora['porcentaje'] < 100 ? ', aunque solo te toque el '.pct($mejorHora['porcentaje'], 0) : '').'.';
            }
        }

        return compact('meses', 'formas', 'conclusion');
    }

    /**
     * (e) Repertorio solicitado: el ingreso de la contratación k se reparte entre los estilos de las
     * canciones pedidas en proporción s_{k,e} / s_k. Ranking de canciones y faltantes en el repertorio.
     */
    public function repertorioSolicitado(): array
    {
        $filas = $this->filas()->keyBy('id');

        $pedidas = DB::table('contratacion_cancion as cc')
            ->join('canciones as ca', 'ca.id', '=', 'cc.cancion_id')
            ->join('generos as g', 'g.id', '=', 'ca.genero_id')
            ->whereIn('cc.contratacion_id', $filas->keys())
            ->select('cc.contratacion_id', 'ca.id', 'ca.titulo', 'g.nombre as estilo')
            ->get();

        $ingresoEstilo = [];
        foreach ($pedidas->groupBy('contratacion_id') as $contratacionId => $canciones) {
            $sk = $canciones->count();
            $monto = $filas[$contratacionId]->monto_neto;
            foreach ($canciones->groupBy('estilo') as $estilo => $deEstilo) {
                $ingresoEstilo[$estilo] = ($ingresoEstilo[$estilo] ?? 0) + $monto * $deEstilo->count() / $sk;
            }
        }
        arsort($ingresoEstilo);

        $miRepertorio = $this->musico->repertorio()->pluck('canciones.id')->flip();
        $ranking = $pedidas->groupBy('id')->map(fn ($g) => [
            'id' => $g->first()->id,
            'titulo' => $g->first()->titulo,
            'estilo' => $g->first()->estilo,
            'pedidos' => $g->count(),
            'en_repertorio' => $miRepertorio->has($g->first()->id),
        ])->sortByDesc('pedidos')->values();

        // Las faltantes se buscan en todas las canciones pedidas, no solo en el top 10.
        $faltantes = $ranking->where('en_repertorio', false)->values();
        $ranking = $ranking->take(10)->merge($faltantes->take(1))->unique('id')->values();

        $conclusion = 'Tus clientes todavía no han pedido canciones en contrataciones realizadas de este período.';
        if ($ranking->isNotEmpty()) {
            $totalIngreso = $this->filas()->sum('monto_neto');
            $topEstilo = array_key_first($ingresoEstilo);
            $conclusion = 'El <b>'.e(mb_strtolower($topEstilo)).'</b> genera el '.pct($totalIngreso > 0 ? $ingresoEstilo[$topEstilo] / $totalIngreso * 100 : 0, 0)
                .' de tus ingresos y "'.e($ranking->first()['titulo']).'" es tu canción más pedida.';
            if ($faltantes->isNotEmpty()) {
                $f = $faltantes->first();
                $conclusion .= ' <b>"'.e($f['titulo']).'"</b> te la pidieron '.$f['pedidos'].' '.($f['pedidos'] === 1 ? 'vez' : 'veces')
                    .' y no está en tu repertorio: agregarla podría sumar contrataciones.';
            } else {
                $conclusion .= ' Todas las canciones más pedidas ya están en tu repertorio.';
            }
        }

        return [
            'estilos' => collect($ingresoEstilo)->map(fn ($v) => round($v, 2)),
            'ranking' => $ranking,
            'faltantes' => $faltantes,
            // Canciones de su repertorio que nadie pidió en el período (candidatas a renovar).
            'sin_pedir' => $this->musico->repertorio()->with('genero')->whereNotIn('canciones.id', $pedidas->pluck('id')->unique())->orderBy('titulo')->get(),
            'conclusion' => $conclusion,
        ];
    }

    /** (f) Ingresos por tipo de evento: cantidad, ingreso, promedio y participación en el total. */
    public function ingresosPorTipoEvento(): array
    {
        $filas = $this->filas();
        $total = $filas->sum('monto_neto');

        $tipos = $filas->groupBy('tipo_evento')->map(fn ($g, $tipo) => [
            'tipo' => $tipo,
            'cantidad' => $g->count(),
            'ingreso' => $g->sum('monto_neto'),
            'promedio' => $g->avg('monto_neto'),
            'participacion' => $total > 0 ? $g->sum('monto_neto') / $total * 100 : 0,
        ])->sortByDesc('ingreso')->values();

        $conclusion = 'No hay contrataciones realizadas en el rango seleccionado.';
        if ($tipos->isNotEmpty()) {
            $mejor = $tipos->sortByDesc('promedio')->first();
            $frecuente = $tipos->sortByDesc('cantidad')->first();
            $conclusion = 'Los eventos de tipo <b>'.e(mb_strtolower($mejor['tipo'])).'</b> dejan el mayor ingreso por contratación ('.dinero($mejor['promedio']).')';
            $conclusion .= $frecuente['tipo'] !== $mejor['tipo']
                ? ', mientras que <b>'.e(mb_strtolower($frecuente['tipo'])).'</b> es el más frecuente ('.$frecuente['cantidad'].' contrataciones, '.dinero($frecuente['promedio']).' en promedio).'
                : ' y además son los más frecuentes.';
        }

        return compact('tipos', 'total', 'conclusion');
    }

    /**
     * (g) Comparación con los N músicos del mismo género principal y ciudad:
     *   Ī_g = (1/N) Σ I_j,  Diferencia = (I_m − Ī_g) / Ī_g × 100
     *   Posición = % de músicos del grupo que ganaron menos que él;  meta = percentil 75 del grupo.
     */
    public function comparacionConSuGenero(): array
    {
        $meses = $this->meses();
        $paresIds = Musico::where('genero_principal_id', $this->musico->genero_principal_id)
            ->where('ciudad_id', $this->musico->ciudad_id)
            ->pluck('id');
        $n = $paresIds->count();

        $porMes = $this->consultaBase()
            ->whereIn('r.musico_id', $paresIds)
            ->selectRaw('r.musico_id, substr(c.fecha_evento, 1, 7) as mes, sum(r.monto_neto) as total')
            ->groupBy('r.musico_id', 'mes')
            ->get();

        $totales = $paresIds->mapWithKeys(fn ($id) => [$id => (float) $porMes->where('musico_id', $id)->sum('total')]);
        $yo = $totales[$this->musico->id] ?? 0.0;
        $promedio = $n > 0 ? $totales->avg() : 0;
        $diferencia = $promedio > 0 ? ($yo - $promedio) / $promedio * 100 : null;

        $otros = $totales->except($this->musico->id);
        $menosQueYo = $otros->filter(fn ($v) => $v < $yo)->count();
        $posicion = $otros->count() > 0 ? $menosQueYo / $otros->count() * 100 : null;
        $p75 = self::percentil($totales->values()->all(), 75);

        $serie = ['yo' => [], 'promedio' => [], 'p75' => []];
        foreach ($meses as $mes) {
            $valores = $paresIds->map(fn ($id) => (float) $porMes->where('musico_id', $id)->where('mes', $mes)->sum('total'))->all();
            $serie['yo'][] = round((float) $porMes->where('musico_id', $this->musico->id)->where('mes', $mes)->sum('total'), 2);
            $serie['promedio'][] = round($n > 0 ? array_sum($valores) / $n : 0, 2);
            $serie['p75'][] = round(self::percentil($valores, 75), 2);
        }

        $genero = $this->musico->generoPrincipal->nombre;
        $ciudad = $this->musico->ciudad->nombre;
        $faltaMensual = max(0, $p75 - $yo) / max(1, count($meses));

        if ($n <= 1) {
            $conclusion = 'Todavía no hay otros músicos de '.e(mb_strtolower($genero)).' en '.e($ciudad).' para comparar.';
        } elseif ($diferencia === null) {
            $conclusion = 'Nadie de tu grupo registra ingresos en este período.';
        } else {
            $conclusion = 'En el período ganaste un <b>'.pct(abs($diferencia), 0).' '.($diferencia >= 0 ? 'más' : 'menos').'</b> que el promedio de los músicos de '
                .e(mb_strtolower($genero)).' en '.e($ciudad).'. ';
            $conclusion .= $yo >= $p75
                ? 'Ya estás en el 25 % superior de tu género.'
                : 'Para entrar al 25 % superior te faltan unos '.dinero($faltaMensual, 0).' al mes.';
        }

        return compact('meses', 'n', 'yo', 'promedio', 'diferencia', 'posicion', 'menosQueYo', 'p75', 'serie', 'genero', 'ciudad', 'conclusion');
    }

    /**
     * (h) Dónde tocar: qué géneros se han tocado en los locales de la ciudad del músico a lo largo del tiempo.
     * El género de cada contratación es el del músico (género principal) o el de la banda que tocó.
     *   participación del género en un local = n_{local,género} / n_{local} × 100
     *   pago promedio = Σ IN_k / n  (ingreso neto por evento, después de la comisión)
     *   tendencia = contrataciones de su género en los últimos 3 meses del rango vs. los 3 anteriores
     *
     * MATCH % con cada local, a partir de sus ÚLTIMAS tocadas (no solo de su género principal):
     *   perfil P = % de cada género en sus últimas 20 tocadas (como solista y con sus bandas)
     *   mezcla Q = % de cada género en las contrataciones del local
     *   afinidad = Σ_g min(P_g, Q_g)                 (0 = nada en común, 1 = idénticos)
     *   éxito    = ocupación promedio del local con esos géneros (asistentes ÷ aforo); 50 % si no hay datos
     *   match    = 70 % · afinidad + 30 % · éxito
     * Recomendación: locales con afinidad > 0 donde todavía no ha tocado, ordenados por match.
     */
    public function dondeTocar(): array
    {
        $meses = $this->meses();
        $miGenero = $this->musico->generoPrincipal;
        $ciudad = $this->musico->ciudad;

        $filas = DB::table('contrataciones as c')
            ->join('locales as l', 'l.id', '=', 'c.local_id')
            ->join('servicios as s', 's.id', '=', 'c.servicio_id')
            ->leftJoin('bandas as b', 'b.id', '=', 's.banda_id')
            ->leftJoin('musicos as m', 'm.id', '=', 's.musico_id')
            ->join('generos as g', 'g.id', '=', DB::raw('coalesce(b.genero_id, m.genero_principal_id)'))
            ->where('c.estado', EstadoContratacion::Realizada->value)
            ->where('l.ciudad_id', $ciudad->id)
            ->where('c.fecha_evento', '>=', $this->desde->toDateString())
            ->where('c.fecha_evento', '<', $this->hasta->copy()->addDay()->toDateString())
            ->select(['c.id', 'c.fecha_evento', 'c.monto_total', 'c.comision', 'c.asistentes', 'l.capacidad', 'l.id as local_id', 'l.nombre as local', 'l.tipo', 'g.id as genero_id', 'g.nombre as genero'])
            ->get()
            ->map(function ($f) {
                $f->mes = substr($f->fecha_evento, 0, 7);
                $f->neto = (float) $f->monto_total - (float) $f->comision;
                $f->ocupacion = $f->asistentes !== null && $f->capacidad > 0 ? (int) $f->asistentes / (int) $f->capacidad * 100 : null;

                return $f;
            });

        // Contrataciones en las que el músico participó (como solista o con una banda).
        $mias = DB::table('repartos')->where('musico_id', $this->musico->id)
            ->whereIn('contratacion_id', $filas->pluck('id'))->pluck('contratacion_id')->flip();

        [$perfil, $nUltimas] = self::perfilUltimasTocadas($this->musico, $this->hasta);
        $ultimas = collect()->pad($nUltimas, null);
        $datosLocales = Local::whereIn('id', $filas->pluck('local_id')->unique())->get()->keyBy('id');

        // 1. Géneros tocados en los locales por mes (top 5 + "Otros").
        $topGeneros = $filas->countBy('genero')->sortDesc()->keys()->take(5)->values();
        $etiqueta = fn ($g) => $topGeneros->contains($g) ? $g : 'Otros';
        $series = $topGeneros->concat(['Otros'])->unique()
            ->map(fn ($g) => [
                'genero' => $g,
                'valores' => array_map(fn ($mes) => $filas->where('mes', $mes)->filter(fn ($f) => $etiqueta($f->genero) === $g)->count(), $meses),
            ])
            ->filter(fn ($s) => array_sum($s['valores']) > 0)
            ->values();

        // 2. Detalle por local.
        $recientes = array_slice($meses, -3);
        $previos = array_slice($meses, -6, 3);
        $locales = $filas->groupBy('local_id')->map(function ($g) use ($miGenero, $mias, $recientes, $previos, $perfil, $datosLocales) {
            $delGenero = $g->where('genero_id', $miGenero->id);
            $mezcla = $g->countBy('genero')->sortDesc();
            $local = $datosLocales[$g->first()->local_id];

            // Match: afinidad entre lo que él toca y lo que suena en el local + éxito (aforo) de esos géneros ahí.
            ['afinidad' => $afinidad, 'exito' => $exito] = self::calcularMatch($perfil, $g);
            $afinidad /= 100;

            return [
                'id' => $local->id,
                'local' => $local->nombre,
                'tipo' => $local->tipo,
                'aforo' => $local->capacidad,
                'dueno_nombre' => $local->dueno_nombre,
                'dueno_telefono' => $local->dueno_telefono,
                'dueno_email' => $local->dueno_email,
                'total' => $g->count(),
                'mi_genero' => $delGenero->count(),
                'participacion' => $g->count() ? $delGenero->count() / $g->count() * 100 : 0,
                'pago_promedio' => $delGenero->count() ? $delGenero->avg('neto') : $g->avg('neto'),
                'genero_dominante' => $mezcla->keys()->first(),
                'mezcla' => $mezcla,
                'mis_veces' => $g->filter(fn ($f) => $mias->has($f->id))->count(),
                'tendencia' => $delGenero->whereIn('mes', $recientes)->count() - $delGenero->whereIn('mes', $previos)->count(),
                'afinidad' => $afinidad * 100,
                'exito' => $exito,
                'match' => round(70 * $afinidad + 0.30 * $exito),
            ];
        })->sortByDesc(fn ($l) => [$l['match'], $l['total']])->values();

        // 3. Recomendados: mayor match (mínimo 50 %) entre los locales con afinidad donde todavía no ha tocado.
        $recomendados = $locales->filter(fn ($l) => $l['afinidad'] > 0 && $l['match'] >= 50 && $l['mis_veces'] === 0)
            ->sortByDesc('match')->values()->take(3);

        // Locales donde el músico YA tocó (lo que se muestra en el panel); el match con locales nuevos va en "Locales".
        $tocados = $locales->filter(fn ($l) => $l['mis_veces'] > 0)->sortByDesc('mis_veces')->values();

        // 4. Mezcla de géneros por local (porcentaje), para los locales donde tocó (hasta 8).
        $mezclaLocales = $tocados->take(8)->values();
        $mezcla = [
            'locales' => $mezclaLocales->pluck('local')->all(),
            'series' => $topGeneros->concat(['Otros'])->unique()->map(fn ($gen) => [
                'genero' => $gen,
                'valores' => $mezclaLocales->map(function (array $l) use ($gen, $topGeneros) {
                    $n = $gen === 'Otros'
                        ? $l['mezcla']->reject(fn ($v, $k) => $topGeneros->contains($k))->sum()
                        : ($l['mezcla'][$gen] ?? 0);

                    return round($n / max(1, $l['total']) * 100, 1);
                })->all(),
            ])->filter(fn ($s) => array_sum($s['valores']) > 0)->values()->all(),
        ];

        // Conclusión
        if ($filas->isEmpty()) {
            $conclusion = 'Todavía no hay contrataciones registradas en locales de '.e($ciudad->nombre).' en este período.';
        } elseif ($perfil->isEmpty()) {
            $conclusion = 'Todavía no tienes tocadas realizadas: cuando las tengas, se calculará tu match con cada local de '.e($ciudad->nombre).'.';
        } else {
            $textoPerfil = $perfil->map(fn ($p, $g) => pct($p * 100, 0).' '.e(mb_strtolower($g)))->take(3)->join(', ', ' y ');
            $conclusion = 'Según tus últimas '.$ultimas->count().' tocadas ('.$textoPerfil.'), ';
            if ($recomendados->isNotEmpty()) {
                $r = $recomendados->first();
                $conclusion .= 'el local con mejor match donde aún no has tocado es <b>'.e($r['local']).'</b> (<b>'.$r['match'].' %</b>): '
                    .'su música coincide en un '.pct($r['afinidad'], 0).' con la tuya y se llena al '.pct($r['exito'], 0).' de su aforo de '.$r['aforo'].' personas.';
                if ($r['dueno_nombre']) {
                    $conclusion .= ' Contacta a '.e($r['dueno_nombre']).' ('.e($r['dueno_telefono']).').';
                }
            } else {
                $mejor = $locales->first();
                $conclusion .= 'tu mejor match es <b>'.e($mejor['local']).'</b> ('.$mejor['match'].' %), donde ya has tocado. No hay locales nuevos con géneros en común contigo.';
            }
        }

        return [
            'meses' => $meses,
            'series' => $series->all(),
            'locales' => $locales,
            'recomendados' => $recomendados,
            'tocados' => $tocados,
            'conclusion_tocados' => $this->conclusionTocados($tocados, $miGenero->nombre, $ciudad->nombre),
            'perfil' => $perfil->map(fn ($p) => $p * 100),
            'ultimas' => $ultimas->count(),
            'mezcla' => $mezcla,
            'genero' => $miGenero->nombre,
            'ciudad' => $ciudad->nombre,
            'total' => $filas->count(),
            'conclusion' => $conclusion,
        ];
    }

    /**
     * (i) Éxito de las tocadas: qué tan lleno estuvo el local.
     *   ocupación_k = asistentes_k / capacidad_local × 100
     * Se compara la ocupación promedio de sus tocadas con la de su género y la de cada género
     * en los locales de su ciudad, por mes y por local. "Lleno" = ocupación ≥ 90 %.
     */
    public function exitoTocadas(): array
    {
        $meses = $this->meses();
        $miGenero = $this->musico->generoPrincipal;
        $ciudad = $this->musico->ciudad;

        $filas = DB::table('contrataciones as c')
            ->join('locales as l', 'l.id', '=', 'c.local_id')
            ->join('servicios as s', 's.id', '=', 'c.servicio_id')
            ->leftJoin('bandas as b', 'b.id', '=', 's.banda_id')
            ->leftJoin('musicos as m', 'm.id', '=', 's.musico_id')
            ->join('generos as g', 'g.id', '=', DB::raw('coalesce(b.genero_id, m.genero_principal_id)'))
            ->where('c.estado', EstadoContratacion::Realizada->value)
            ->where('l.ciudad_id', $ciudad->id)
            ->whereNotNull('c.asistentes')
            ->where('l.capacidad', '>', 0)
            ->where('c.fecha_evento', '>=', $this->desde->toDateString())
            ->where('c.fecha_evento', '<', $this->hasta->copy()->addDay()->toDateString())
            ->select(['c.id', 'c.fecha_evento', 'c.asistentes', 'l.capacidad', 'l.id as local_id', 'l.nombre as local', 'g.id as genero_id', 'g.nombre as genero'])
            ->get()
            ->map(function ($f) {
                $f->mes = substr($f->fecha_evento, 0, 7);
                $f->asistentes = (int) $f->asistentes;
                $f->ocupacion = $f->asistentes / (int) $f->capacidad * 100;

                return $f;
            });

        $mias = DB::table('repartos')->where('musico_id', $this->musico->id)
            ->whereIn('contratacion_id', $filas->pluck('id'))->pluck('contratacion_id')->flip();
        $misFilas = $filas->filter(fn ($f) => $mias->has($f->id));
        $delGenero = $filas->where('genero_id', $miGenero->id);

        $resumen = fn ($g) => [
            'n' => $g->count(),
            'ocupacion' => $g->count() ? $g->avg('ocupacion') : null,
            'asistentes' => $g->count() ? $g->avg('asistentes') : null,
            'llenos' => $g->count() ? $g->filter(fn ($f) => $f->ocupacion >= 90)->count() / $g->count() * 100 : null,
        ];

        $yo = $resumen($misFilas);
        $genero = $resumen($delGenero);
        $general = $resumen($filas);

        // Ocupación promedio por género (todos los géneros que tocaron en locales de la ciudad).
        $porGenero = $filas->groupBy('genero')
            ->map(fn ($g, $nombre) => ['genero' => $nombre, 'es_mio' => $nombre === $miGenero->nombre] + $resumen($g))
            ->sortByDesc('ocupacion')->values();

        // Evolución mensual: tú vs. tu género vs. todos.
        $serie = ['yo' => [], 'genero' => [], 'general' => []];
        foreach ($meses as $mes) {
            $serie['yo'][] = ($x = $misFilas->where('mes', $mes))->count() ? round($x->avg('ocupacion'), 1) : null;
            $serie['genero'][] = ($x = $delGenero->where('mes', $mes))->count() ? round($x->avg('ocupacion'), 1) : null;
            $serie['general'][] = ($x = $filas->where('mes', $mes))->count() ? round($x->avg('ocupacion'), 1) : null;
        }

        // Por local: qué género lo llena más y cómo te fue a ti.
        $porLocal = $filas->groupBy('local_id')->map(function ($g) use ($mias, $miGenero) {
            $mios = $g->filter(fn ($f) => $mias->has($f->id));
            $candidatos = $g->groupBy('genero')->filter(fn ($x) => $x->count() >= 2);
            $mejor = ($candidatos->isNotEmpty() ? $candidatos : $g->groupBy('genero'))
                ->map(fn ($x) => $x->avg('ocupacion'))->sortDesc();

            return [
                'local' => $g->first()->local,
                'capacidad' => (int) $g->first()->capacidad,
                'n' => $g->count(),
                'ocupacion' => $g->avg('ocupacion'),
                'ocupacion_genero' => ($x = $g->where('genero_id', $miGenero->id))->count() ? $x->avg('ocupacion') : null,
                'mis_tocadas' => $mios->count(),
                'mi_ocupacion' => $mios->count() ? $mios->avg('ocupacion') : null,
                'mis_asistentes' => $mios->count() ? $mios->avg('asistentes') : null,
                'mejor_genero' => $mejor->keys()->first(),
                'mejor_ocupacion' => $mejor->first(),
            ];
        })->sortByDesc(fn ($l) => [$l['mis_tocadas'], $l['n']])->values();

        // Conclusión
        $nombreGenero = mb_strtolower($miGenero->nombre);
        if ($filas->isEmpty()) {
            $conclusion = 'Todavía no hay tocadas con asistencia registrada en locales de '.e($ciudad->nombre).' en este período.';
        } elseif ($misFilas->isEmpty()) {
            $conclusion = 'Aún no tienes tocadas en locales con asistencia registrada. En '.e($ciudad->nombre).' la '.e($nombreGenero).' llena en promedio el '
                .pct($genero['ocupacion'] ?? 0, 0).' de los locales; el género que más los llena es <b>'.e($porGenero->first()['genero']).'</b> ('.pct($porGenero->first()['ocupacion'], 0).').';
        } else {
            $conclusion = 'Tus tocadas llenan en promedio el <b>'.pct($yo['ocupacion'], 0).'</b> del local ('.round($yo['asistentes']).' personas), frente al '
                .pct($genero['ocupacion'] ?? 0, 0).' de la '.e($nombreGenero).' y el '.pct($general['ocupacion'], 0).' de todos los géneros en '.e($ciudad->nombre).'. ';
            $mejorSala = $porLocal->filter(fn ($l) => $l['mis_tocadas'] >= 2)->sortByDesc('mi_ocupacion')->first();
            if ($mejorSala) {
                $conclusion .= 'Donde más gente convocas es <b>'.e($mejorSala['local']).'</b> ('.pct($mejorSala['mi_ocupacion'], 0).' de su capacidad). ';
            }
            $top = $porGenero->first();
            $conclusion .= $top['es_mio']
                ? 'Tu género es el que más llena los locales de la ciudad.'
                : 'El género que más llena los locales es <b>'.e(mb_strtolower($top['genero'])).'</b> ('.pct($top['ocupacion'], 0).').';
        }

        return [
            'meses' => $meses,
            'yo' => $yo,
            'genero_resumen' => $genero,
            'general' => $general,
            'por_genero' => $porGenero,
            'serie' => $serie,
            'por_local' => $porLocal,
            'genero' => $miGenero->nombre,
            'ciudad' => $ciudad->nombre,
            'conclusion' => $conclusion,
        ];
    }

    /**
     * (j) Precio vs. mercado: para cada servicio activo del músico (solista o con sus bandas) compara su precio por hora
     * con el de los servicios del mismo tipo y forma (solista/banda), del mismo género y ciudad:
     *   precio/h = precio_base / duración;  diferencia = (tuyo − promedio) / promedio × 100
     *   posición = % de servicios del mercado más baratos que el tuyo
     *   demanda  = contrataciones realizadas del servicio en el rango vs. el promedio del mercado
     */
    public function precioMercado(): array
    {
        $bandaIds = $this->musico->bandaIds();
        /** @var Collection<int, Servicio> $mios */
        $mios = Servicio::with(['tipo', 'banda', 'musico'])->where('activo', true)
            ->where(fn ($q) => $q->where('musico_id', $this->musico->id)->when($bandaIds, fn ($w) => $w->orWhereIn('banda_id', $bandaIds)))
            ->orderBy('nombre')->get();

        $demanda = DB::table('contrataciones')
            ->where('estado', EstadoContratacion::Realizada->value)
            ->where('fecha_evento', '>=', $this->desde->toDateString())
            ->where('fecha_evento', '<', $this->hasta->copy()->addDay()->toDateString())
            ->selectRaw('servicio_id, count(*) as n')->groupBy('servicio_id')->pluck('n', 'servicio_id');

        $items = $mios->map(function (Servicio $s) use ($demanda) {
            $esBanda = $s->esDeBanda();
            $generoId = $esBanda ? $s->banda->genero_id : $s->musico->genero_principal_id;
            $ciudadId = $esBanda ? $s->banda->ciudad_id : $s->musico->ciudad_id;

            $mercado = Servicio::where('activo', true)->where('id', '!=', $s->id)->where('tipo_servicio_id', $s->tipo_servicio_id)
                ->when($esBanda,
                    fn ($q) => $q->whereHas('banda', fn ($b) => $b->where('genero_id', $generoId)->where('ciudad_id', $ciudadId)),
                    fn ($q) => $q->whereHas('musico', fn ($m) => $m->where('genero_principal_id', $generoId)->where('ciudad_id', $ciudadId)))
                ->get();
            $precios = $mercado->map(fn ($x) => (float) $x->precio_base / max(0.5, $x->duracion_horas));
            $tuyo = (float) $s->precio_base / max(0.5, $s->duracion_horas);
            $promedio = $precios->avg();
            $miDemanda = (int) ($demanda[$s->id] ?? 0);
            $demandaMercado = $mercado->isNotEmpty() ? $mercado->avg(fn ($x) => (int) ($demanda[$x->id] ?? 0)) : null;
            $diferencia = $promedio ? ($tuyo - $promedio) / $promedio * 100 : null;

            return [
                'servicio' => $s->nombre,
                'tipo' => $s->tipo->nombre,
                'forma' => $esBanda ? 'Con '.$s->banda->nombre : 'Solista',
                'genero' => $esBanda ? $s->banda->genero->nombre : $s->musico->generoPrincipal->nombre,
                'precio_hora' => $tuyo,
                'competidores' => $mercado->count(),
                'promedio' => $promedio,
                'minimo' => $precios->min(),
                'maximo' => $precios->max(),
                'diferencia' => $diferencia,
                'posicion' => $precios->isNotEmpty() ? $precios->filter(fn ($p) => $p < $tuyo)->count() / $precios->count() * 100 : null,
                'demanda' => $miDemanda,
                'demanda_mercado' => $demandaMercado,
                'recomendacion' => self::recomendacionPrecio($diferencia, $miDemanda, $demandaMercado),
            ];
        })->values();

        $conMercado = $items->whereNotNull('diferencia');
        if ($conMercado->isEmpty()) {
            $conclusion = 'No hay servicios del mismo tipo y género en tu ciudad para comparar precios.';
        } else {
            $oportunidad = $conMercado->filter(fn ($i) => $i['recomendacion']['clave'] === 'subir')->sortBy('diferencia')->first()
                ?? $conMercado->filter(fn ($i) => $i['recomendacion']['clave'] === 'bajar')->sortByDesc('diferencia')->first();
            $conclusion = $oportunidad
                ? 'Tu <b>'.e(mb_strtolower($oportunidad['servicio'])).'</b> ('.e(mb_strtolower($oportunidad['forma'])).') cuesta '.dinero($oportunidad['precio_hora'], 0).' por hora, un '
                    .pct(abs($oportunidad['diferencia']), 0).' '.($oportunidad['diferencia'] < 0 ? 'menos' : 'más').' que el promedio de '.e(mb_strtolower($oportunidad['genero'])).' ('
                    .dinero($oportunidad['promedio'], 0).'), y la contrataron '.$oportunidad['demanda'].' veces frente a '.number_format($oportunidad['demanda_mercado'], 1, ',', '.').' en promedio del mercado: '
                    .mb_strtolower($oportunidad['recomendacion']['texto']).'.'
                : 'Tus precios están en línea con el mercado de tu género y ciudad.';
        }

        return ['items' => $items, 'conclusion' => $conclusion];
    }

    /** Regla de recomendación de precio según la diferencia con el mercado y la demanda relativa. */
    public static function recomendacionPrecio(?float $diferencia, int $demanda, ?float $demandaMercado): array
    {
        if ($diferencia === null) {
            return ['clave' => 'sin_mercado', 'texto' => 'Sin competencia para comparar'];
        }
        $masDemanda = $demanda >= ($demandaMercado ?? 0);

        return match (true) {
            $diferencia <= -10 && $masDemanda => ['clave' => 'subir', 'texto' => 'Cobras menos y te contratan más: podrías subir tu precio'],
            $diferencia <= -10 => ['clave' => 'revisar', 'texto' => 'Cobras menos y aun así te contratan menos: el precio no es el problema'],
            $diferencia >= 10 && ! $masDemanda => ['clave' => 'bajar', 'texto' => 'Cobras más y te contratan menos: considera bajar tu precio'],
            $diferencia >= 10 => ['clave' => 'justificado', 'texto' => 'Cobras más y aun así te contratan: tu precio está justificado'],
            default => ['clave' => 'competitivo', 'texto' => 'Precio en línea con el mercado'],
        };
    }

    /**
     * (k) Temporada alta y baja. Índice estacional de cada tipo de evento en el mercado de su género y ciudad:
     *   índice_{tipo,mes} = contrataciones del mes / promedio mensual del tipo   (alta ≥ 1,25 · baja ≤ 0,75)
     * y lo compara con su propia actividad mes a mes (también como índice sobre su promedio mensual).
     */
    public function temporada(): array
    {
        $meses = $this->meses();
        $generoId = $this->musico->genero_principal_id;

        $mercado = DB::table('contrataciones as c')
            ->join('servicios as s', 's.id', '=', 'c.servicio_id')
            ->join('tipos_evento as te', 'te.id', '=', 'c.tipo_evento_id')
            ->leftJoin('bandas as b', 'b.id', '=', 's.banda_id')
            ->leftJoin('musicos as m', 'm.id', '=', 's.musico_id')
            ->where('c.estado', EstadoContratacion::Realizada->value)
            ->whereRaw('coalesce(b.genero_id, m.genero_principal_id) = ?', [$generoId])
            ->whereRaw('coalesce(b.ciudad_id, m.ciudad_id) = ?', [$this->musico->ciudad_id])
            ->where('c.fecha_evento', '>=', $this->desde->toDateString())
            ->where('c.fecha_evento', '<', $this->hasta->copy()->addDay()->toDateString())
            ->select(['c.id', 'c.fecha_evento', 'te.nombre as tipo'])
            ->get()
            ->map(function ($f) {
                $f->mes = substr($f->fecha_evento, 0, 7);

                return $f;
            });

        $indice = function (Collection $filas) use ($meses) {
            $conteo = array_map(fn ($m) => $filas->where('mes', $m)->count(), $meses);
            $prom = count($meses) ? array_sum($conteo) / count($meses) : 0;

            return ['conteo' => $conteo, 'indice' => array_map(fn ($n) => $prom > 0 ? round($n / $prom, 2) : 0, $conteo)];
        };

        $tipos = $mercado->groupBy('tipo')->map(fn ($g, $tipo) => ['tipo' => $tipo] + $indice($g))
            ->sortByDesc(fn ($t) => array_sum($t['conteo']))->values();
        $mercadoTotal = $indice($mercado);
        $mio = $indice($this->filas()->map(fn ($f) => (object) ['mes' => $f->mes]));

        // Conclusión
        $altas = $tipos->map(function ($t) use ($meses) {
            $picos = collect($t['indice'])->filter(fn ($i) => $i >= 1.25)->keys()->map(fn ($k) => mes_corto($meses[$k]));

            return $picos->isNotEmpty() ? '<b>'.e(mb_strtolower($t['tipo'])).'</b> en '.$picos->join(', ', ' y ') : null;
        })->filter()->take(3);
        $flojos = collect($mio['indice'])->sort()->keys()->take(2)->map(fn ($k) => mes_corto($meses[$k]));
        $oportunidades = collect($meses)->keys()->filter(fn ($k) => $mercadoTotal['indice'][$k] >= 1.15 && $mio['indice'][$k] < 0.9)
            ->map(fn ($k) => mes_corto($meses[$k]));

        $conclusion = $mercado->isEmpty()
            ? 'No hay contrataciones de tu género en tu ciudad en este período.'
            : ($altas->isNotEmpty() ? 'Temporada alta: '.$altas->join('; ').'. ' : '')
                .'Tus meses más flojos fueron '.$flojos->join(' y ').': buen momento para promociones.'
                .($oportunidades->isNotEmpty() ? ' En '.$oportunidades->join(', ', ' y ').' el mercado subió pero tú no: ahí hay contrataciones que no estás tomando.' : '');

        return compact('meses', 'tipos', 'mercadoTotal', 'mio', 'conclusion');
    }

    /**
     * (l) Tasa de aceptación: cómo terminan las solicitudes (realizadas, en curso, rechazadas, canceladas, por responder)
     * y el tiempo de respuesta (respondida_en − created_at), comparado con las de su género en su ciudad.
     */
    public function tasaAceptacion(): array
    {
        $rango = fn ($q) => $q->where('c.fecha_evento', '>=', $this->desde->toDateString())
            ->where('c.fecha_evento', '<', $this->hasta->copy()->addDay()->toDateString());
        $campos = ['c.id', 'c.estado', 'c.created_at', 'c.respondida_en'];

        $mias = Contratacion::query()->deMusico($this->musico)
            ->where('fecha_evento', '>=', $this->desde->toDateString())
            ->where('fecha_evento', '<', $this->hasta->copy()->addDay()->toDateString())
            ->toBase()->get(['id', 'estado', 'created_at', 'respondida_en']);
        $genero = DB::table('contrataciones as c')
            ->join('servicios as s', 's.id', '=', 'c.servicio_id')
            ->leftJoin('bandas as b', 'b.id', '=', 's.banda_id')
            ->leftJoin('musicos as m', 'm.id', '=', 's.musico_id')
            ->whereRaw('coalesce(b.genero_id, m.genero_principal_id) = ?', [$this->musico->genero_principal_id])
            ->whereRaw('coalesce(b.ciudad_id, m.ciudad_id) = ?', [$this->musico->ciudad_id])
            ->tap($rango)->get($campos);

        $yo = self::resumenTasa($mias);
        $gen = self::resumenTasa($genero);

        // ¿Responder rápido reduce cancelaciones? (en el mercado de su género)
        $respondidas = $genero->filter(fn ($f) => $f->respondida_en);
        $horas = fn ($f) => Carbon::parse($f->created_at)->diffInMinutes(Carbon::parse($f->respondida_en)) / 60;
        $rapidas = $respondidas->filter(fn ($f) => $horas($f) < 24);
        $lentas = $respondidas->filter(fn ($f) => $horas($f) >= 24);
        $cancelaRapida = $rapidas->count() ? $rapidas->where('estado', 'cancelada')->count() / $rapidas->count() * 100 : null;
        $cancelaLenta = $lentas->count() ? $lentas->where('estado', 'cancelada')->count() / $lentas->count() * 100 : null;

        if ($yo['n'] === 0) {
            $conclusion = 'No recibiste solicitudes con fecha en este período.';
        } else {
            $conclusion = 'Concretas el <b>'.pct($yo['realizadas'], 0).'</b> de tus solicitudes frente al '.pct($gen['realizadas'], 0).' de tu género; rechazas el '
                .pct($yo['rechazadas'], 0).' (tu género, '.pct($gen['rechazadas'], 0).'). Respondes en <b>'.number_format($yo['horas_respuesta'] ?? 0, 1, ',', '.').' h</b> en promedio (tu género, '
                .number_format($gen['horas_respuesta'] ?? 0, 1, ',', '.').' h).';
            if ($cancelaRapida !== null && $cancelaLenta !== null) {
                $conclusion .= ' En tu género, cuando se responde en menos de 24 h el cliente cancela el '.pct($cancelaRapida, 0).' de las veces, y cuando se tarda más, el '.pct($cancelaLenta, 0).'.';
            }
        }

        return ['yo' => $yo, 'genero' => $gen, 'cancela_rapida' => $cancelaRapida, 'cancela_lenta' => $cancelaLenta, 'conclusion' => $conclusion];
    }

    /** Distribución de desenlaces y tiempos de respuesta de un conjunto de solicitudes. */
    public static function resumenTasa(Collection $filas): array
    {
        $n = $filas->count();
        $pct = fn (array $estados) => $n ? $filas->whereIn('estado', $estados)->count() / $n * 100 : 0;
        $tiempos = $filas->filter(fn ($f) => $f->respondida_en && $f->created_at)
            ->map(fn ($f) => Carbon::parse($f->created_at)->diffInMinutes(Carbon::parse($f->respondida_en)) / 60);

        return [
            'n' => $n,
            'realizadas' => $pct(['realizada']),
            'en_curso' => $pct(['aceptada', 'confirmada']),
            'rechazadas' => $pct(['rechazada']),
            'canceladas' => $pct(['cancelada']),
            'por_responder' => $pct(['solicitada']),
            'horas_respuesta' => $tiempos->isNotEmpty() ? $tiempos->avg() : null,
            'en_24h' => $tiempos->isNotEmpty() ? $tiempos->filter(fn ($h) => $h < 24)->count() / $tiempos->count() * 100 : null,
        ];
    }

    /**
     * (n) Clientes que repiten, sobre sus contrataciones realizadas del rango:
     *   tasa de recontratación = clientes con ≥ 2 contrataciones / clientes × 100
     *   concentración = ingresos de sus 3 mejores clientes / ingresos totales × 100
     * Se compara con el mercado de su género y ciudad (pares proveedor–cliente).
     */
    public function clientesRecurrentes(): array
    {
        $filas = DB::table('repartos as r')
            ->join('contrataciones as c', 'c.id', '=', 'r.contratacion_id')
            ->join('users as u', 'u.id', '=', 'c.cliente_id')
            ->where('r.musico_id', $this->musico->id)
            ->where('c.estado', EstadoContratacion::Realizada->value)
            ->where('c.fecha_evento', '>=', $this->desde->toDateString())
            ->where('c.fecha_evento', '<', $this->hasta->copy()->addDay()->toDateString())
            ->select(['c.cliente_id', 'u.name', 'c.fecha_evento', 'r.monto_neto'])
            ->get();

        $clientes = $filas->groupBy('cliente_id')->map(fn ($g) => [
            'nombre' => $g->first()->name,
            'veces' => $g->count(),
            'ingreso' => $g->sum(fn ($f) => (float) $f->monto_neto),
            'ultima' => $g->max('fecha_evento'),
        ])->sortByDesc('ingreso')->values();

        $total = $clientes->sum('ingreso');
        $repiten = $clientes->where('veces', '>=', 2);

        // Mercado: pares (proveedor, cliente) de su género y ciudad.
        $pares = DB::table('contrataciones as c')
            ->join('servicios as s', 's.id', '=', 'c.servicio_id')
            ->leftJoin('bandas as b', 'b.id', '=', 's.banda_id')
            ->leftJoin('musicos as m', 'm.id', '=', 's.musico_id')
            ->where('c.estado', EstadoContratacion::Realizada->value)
            ->whereRaw('coalesce(b.genero_id, m.genero_principal_id) = ?', [$this->musico->genero_principal_id])
            ->whereRaw('coalesce(b.ciudad_id, m.ciudad_id) = ?', [$this->musico->ciudad_id])
            ->where('c.fecha_evento', '>=', $this->desde->toDateString())
            ->where('c.fecha_evento', '<', $this->hasta->copy()->addDay()->toDateString())
            ->selectRaw('s.musico_id, s.banda_id, c.cliente_id, count(*) as n')
            ->groupBy('s.musico_id', 's.banda_id', 'c.cliente_id')
            ->get();

        $yo = [
            'clientes' => $clientes->count(),
            'tasa' => $clientes->count() ? $repiten->count() / $clientes->count() * 100 : null,
            'por_cliente' => $clientes->count() ? $filas->count() / $clientes->count() : null,
            'ingreso_cliente' => $clientes->count() ? $total / $clientes->count() : null,
            'ingreso_fieles' => $total > 0 ? $repiten->sum('ingreso') / $total * 100 : null,
            'concentracion' => $total > 0 ? $clientes->take(3)->sum('ingreso') / $total * 100 : null,
        ];
        $genero = [
            'tasa' => $pares->count() ? $pares->where('n', '>=', 2)->count() / $pares->count() * 100 : null,
            'por_cliente' => $pares->count() ? $pares->sum('n') / $pares->count() : null,
        ];
        $distribucion = [
            '1 vez' => $clientes->where('veces', 1)->count(),
            '2 veces' => $clientes->where('veces', 2)->count(),
            '3 veces' => $clientes->where('veces', 3)->count(),
            '4 o más' => $clientes->where('veces', '>=', 4)->count(),
        ];

        if ($clientes->isEmpty()) {
            $conclusion = 'No tienes contrataciones realizadas en este período.';
        } else {
            $mejor = $clientes->first();
            $conclusion = 'El <b>'.pct($yo['tasa'], 0).'</b> de tus clientes te volvió a contratar (tu género, '.pct($genero['tasa'] ?? 0, 0).'). '
                .'Los clientes que repiten generan el '.pct($yo['ingreso_fieles'], 0).' de tus ingresos; tu mejor cliente es <b>'.e($mejor['nombre']).'</b> ('
                .$mejor['veces'].' '.($mejor['veces'] === 1 ? 'vez' : 'veces').', '.dinero($mejor['ingreso'], 0).'). ';
            $conclusion .= $yo['concentracion'] >= 40
                ? 'Ojo: tus 3 mejores clientes concentran el '.pct($yo['concentracion'], 0).' de tus ingresos; si alguno deja de contratarte, lo notarás.'
                : 'Tus ingresos están bien repartidos: tus 3 mejores clientes suman el '.pct($yo['concentracion'], 0).'.';
        }

        return ['yo' => $yo, 'genero' => $genero, 'top' => $clientes->take(5), 'distribucion' => $distribucion, 'conclusion' => $conclusion];
    }

    /**
     * (o) Reputación: calificaciones de sus contrataciones realizadas del rango, por servicio, tipo de evento y local;
     * distribución de estrellas, comparación con su género y relación con la ocupación del local.
     */
    public function reputacion(): array
    {
        $base = fn () => DB::table('resenas as re')
            ->join('contrataciones as c', 'c.id', '=', 're.contratacion_id')
            ->join('servicios as s', 's.id', '=', 'c.servicio_id')
            ->where('c.estado', EstadoContratacion::Realizada->value)
            ->where('c.fecha_evento', '>=', $this->desde->toDateString())
            ->where('c.fecha_evento', '<', $this->hasta->copy()->addDay()->toDateString());

        $mias = $base()
            ->join('repartos as r', fn ($j) => $j->on('r.contratacion_id', '=', 'c.id')->where('r.musico_id', $this->musico->id))
            ->join('tipos_servicio as ts', 'ts.id', '=', 's.tipo_servicio_id')
            ->join('tipos_evento as te', 'te.id', '=', 'c.tipo_evento_id')
            ->leftJoin('locales as l', 'l.id', '=', 'c.local_id')
            ->select(['re.puntuacion', 'ts.nombre as servicio', 'te.nombre as evento', 'l.nombre as local', 'c.asistentes', 'l.capacidad'])
            ->get()
            ->map(function ($f) {
                $f->puntuacion = (int) $f->puntuacion;
                $f->ocupacion = $f->asistentes !== null && $f->capacidad > 0 ? (int) $f->asistentes / (int) $f->capacidad * 100 : null;

                return $f;
            });

        $promedioGenero = $base()
            ->leftJoin('bandas as b', 'b.id', '=', 's.banda_id')
            ->leftJoin('musicos as m', 'm.id', '=', 's.musico_id')
            ->whereRaw('coalesce(b.genero_id, m.genero_principal_id) = ?', [$this->musico->genero_principal_id])
            ->whereRaw('coalesce(b.ciudad_id, m.ciudad_id) = ?', [$this->musico->ciudad_id])
            ->avg('re.puntuacion');

        $agrupar = fn (string $campo, int $minimo = 1) => $mias->whereNotNull($campo)->groupBy($campo)
            ->map(fn ($g, $k) => ['nombre' => $k, 'promedio' => $g->avg('puntuacion'), 'n' => $g->count()])
            ->where('n', '>=', $minimo)->sortByDesc('promedio')->values();

        $porServicio = $agrupar('servicio');
        $porEvento = $agrupar('evento');
        $porLocal = $agrupar('local', 2);
        $distribucion = collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($e) => [$e => $mias->where('puntuacion', $e)->count()]);
        $cinco = $mias->where('puntuacion', 5)->whereNotNull('ocupacion');
        $menos = $mias->where('puntuacion', '<', 5)->whereNotNull('ocupacion');

        $yo = [
            'promedio' => $mias->avg('puntuacion'),
            'n' => $mias->count(),
            'cinco' => $mias->count() ? $mias->where('puntuacion', 5)->count() / $mias->count() * 100 : null,
            'ocupacion_cinco' => $cinco->count() ? $cinco->avg('ocupacion') : null,
            'ocupacion_menos' => $menos->count() ? $menos->avg('ocupacion') : null,
        ];

        if ($mias->isEmpty()) {
            $conclusion = 'Todavía no tienes reseñas en este período.';
        } else {
            $conclusion = 'Tu calificación es <b>'.number_format($yo['promedio'], 2, ',', '.').' ★</b> con '.$yo['n'].' reseñas (tu género, '
                .number_format((float) $promedioGenero, 2, ',', '.').' ★). ';
            if ($porEvento->count() > 1) {
                $conclusion .= 'Donde mejor te califican es en <b>'.e(mb_strtolower($porEvento->first()['nombre'])).'</b> ('.number_format($porEvento->first()['promedio'], 1, ',', '.')
                    .' ★) y donde peor, en <b>'.e(mb_strtolower($porEvento->last()['nombre'])).'</b> ('.number_format($porEvento->last()['promedio'], 1, ',', '.').' ★). ';
            }
            if ($yo['ocupacion_cinco'] !== null && $yo['ocupacion_menos'] !== null) {
                $conclusion .= 'Tus tocadas de 5 ★ fueron en locales llenos al '.pct($yo['ocupacion_cinco'], 0).', y las de menos estrellas al '.pct($yo['ocupacion_menos'], 0).': '
                    .match (true) {
                        $yo['ocupacion_cinco'] - $yo['ocupacion_menos'] >= 5 => 'un público más grande se traduce en mejores reseñas.',
                        $yo['ocupacion_menos'] - $yo['ocupacion_cinco'] >= 5 => 'curiosamente, te califican mejor en eventos con menos público.',
                        default => 'el tamaño del público casi no influye en tus reseñas.',
                    };
            }
        }

        return [
            'yo' => $yo, 'promedio_genero' => $promedioGenero !== null ? (float) $promedioGenero : null,
            'distribucion' => $distribucion, 'por_servicio' => $porServicio, 'por_evento' => $porEvento, 'por_local' => $porLocal,
            'conclusion' => $conclusion,
        ];
    }

    /**
     * (p) Proyección de ingresos de los próximos 3 meses (desde hoy):
     *   confirmado = su parte de las contrataciones aceptadas o confirmadas de ese mes
     *   estimado   = ingreso promedio mensual de los últimos 12 meses × índice del mismo mes del año anterior
     *   por llenar = estimado − confirmado  (≈ tocadas que faltan = por llenar ÷ ingreso promedio por tocada)
     */
    public function proyeccion(): array
    {
        $inicio = now()->startOfMonth();
        $historial = DB::table('repartos as r')
            ->join('contrataciones as c', 'c.id', '=', 'r.contratacion_id')
            ->where('r.musico_id', $this->musico->id)
            ->where('c.estado', EstadoContratacion::Realizada->value)
            ->where('c.fecha_evento', '>=', $inicio->copy()->subMonths(12)->toDateString())
            ->where('c.fecha_evento', '<', $inicio->toDateString())
            ->selectRaw('substr(c.fecha_evento, 1, 7) as mes, sum(r.monto_neto) as ingreso, count(*) as n')
            ->groupBy('mes')->get()->keyBy('mes');
        $promedioMensual = $historial->sum(fn ($m) => (float) $m->ingreso) / 12;
        $porTocada = $historial->sum('n') ? $historial->sum(fn ($m) => (float) $m->ingreso) / $historial->sum('n') : 0;

        /** @var Collection<int, Contratacion> $futuras */
        $futuras = Contratacion::query()->deMusico($this->musico)
            ->with(['repartos', 'servicio.banda.integrantes', 'servicio.musico'])
            ->whereIn('estado', [EstadoContratacion::Aceptada->value, EstadoContratacion::Confirmada->value, EstadoContratacion::Solicitada->value])
            ->where('fecha_evento', '>=', now()->toDateString())
            ->where('fecha_evento', '<', $inicio->copy()->addMonths(3)->toDateString())
            ->get();

        $meses = collect(range(0, 2))->map(function ($i) use ($inicio, $historial, $promedioMensual, $porTocada, $futuras) {
            $mes = $inicio->copy()->addMonths($i);
            $clave = $mes->format('Y-m');
            $delMes = $futuras->filter(fn ($c) => $c->fecha_evento->format('Y-m') === $clave);
            $confirmado = $delMes->filter(fn ($c) => $c->estado !== EstadoContratacion::Solicitada)->sum(fn ($c) => $c->parteDe($this->musico));
            $pendiente = $delMes->filter(fn ($c) => $c->estado === EstadoContratacion::Solicitada)->sum(fn ($c) => $c->parteDe($this->musico));
            $anioPasado = $historial->get($mes->copy()->subYear()->format('Y-m'));
            $indice = $promedioMensual > 0 && $anioPasado ? (float) $anioPasado->ingreso / $promedioMensual : 1.0;
            $estimado = $promedioMensual * $indice;
            $porLlenar = max(0, $estimado - $confirmado);

            return [
                'mes' => $clave,
                'confirmado' => $confirmado,
                'pendiente' => $pendiente,
                'indice' => $indice,
                'estimado' => $estimado,
                'por_llenar' => $porLlenar,
                'tocadas_faltan' => $porTocada > 0 ? (int) ceil($porLlenar / $porTocada) : null,
                'avance' => $estimado > 0 ? min(100, $confirmado / $estimado * 100) : null,
            ];
        });

        $primero = $meses->first();
        $conclusion = $promedioMensual <= 0
            ? 'Aún no hay historial suficiente para proyectar tus ingresos.'
            : 'Para <b>'.mes_corto($primero['mes']).'</b> ya tienes '.dinero($primero['confirmado'], 0).' confirmados de unos '.dinero($primero['estimado'], 0)
                .' que sueles ganar ese mes (índice '.number_format($primero['indice'], 2, ',', '.').' respecto a tu promedio): te faltan unos <b>'.dinero($primero['por_llenar'], 0).'</b>'
                .($primero['tocadas_faltan'] ? ', aproximadamente '.$primero['tocadas_faltan'].' tocadas' : '').'. '
                .'En los próximos 3 meses podrías ganar unos '.dinero($meses->sum('estimado'), 0).' y llevas confirmado el '.pct($meses->sum('estimado') > 0 ? $meses->sum('confirmado') / $meses->sum('estimado') * 100 : 0, 0).'.';

        return ['meses' => $meses, 'promedio_mensual' => $promedioMensual, 'por_tocada' => $porTocada, 'conclusion' => $conclusion];
    }

    /**
     * (q) Demanda no atendida y precio dinámico. Usa las solicitudes perdidas (clientes que quisieron contratarlo
     * en una fecha en la que su agenda estaba ocupada):
     *   ingreso perdido     = Σ monto estimado × (1 − c) × su porcentaje en el servicio
     *   saturación (día d)  = perdidas_d / (realizadas_d + perdidas_d) × 100
     *   costo de oportunidad = perdidas mejor pagadas que la contratación que ocupaba la agenda
     *   multiplicador (día d) = 1 + min(30 %, saturación × 0,6) si hay ≥ 10 pedidos ese día y saturación ≥ 15 %;
     *                           0,9 (promoción) si el día tiene menos de la mitad de las tocadas promedio
     */
    public function demandaNoAtendida(): array
    {
        $bandaIds = $this->musico->bandaIds();
        $servicios = Servicio::with(['tipo', 'musico', 'banda.integrantes'])
            ->where(fn ($q) => $q->where('musico_id', $this->musico->id)->when($bandaIds, fn ($w) => $w->orWhereIn('banda_id', $bandaIds)))
            ->get()->keyBy('id');
        $miPorcentaje = $servicios->map(fn (Servicio $s) => (float) ($s->participantes()->get($this->musico->id) ?? 0));
        $comision = (float) config('musiconecta.comision');

        /** @var Collection<int, SolicitudPerdida> $perdidas */
        $perdidas = SolicitudPerdida::with(['ocupadoPor.repartos', 'ocupadoPor.servicio.banda.integrantes', 'ocupadoPor.servicio.musico'])
            ->whereIn('servicio_id', $servicios->keys())
            ->where('fecha_evento', '>=', $this->desde->toDateString())
            ->where('fecha_evento', '<', $this->hasta->copy()->addDay()->toDateString())
            ->get()
            ->map(function (SolicitudPerdida $p) use ($miPorcentaje, $comision, $servicios) {
                $p->mi_parte = (float) $p->monto_estimado * (1 - $comision) * ($miPorcentaje[$p->servicio_id] ?? 0) / 100;
                $p->dia = $p->fecha_evento->dayOfWeekIso;
                $p->mes = $p->fecha_evento->format('Y-m');
                $p->servicio_nombre = $servicios[$p->servicio_id]->nombre;
                $p->ocupante_parte = $p->ocupadoPor && $p->ocupadoPor->participa($this->musico) ? $p->ocupadoPor->parteDe($this->musico) : null;

                return $p;
            });

        $realizadas = $this->filas()->map(function ($f) {
            $f->dia = Carbon::parse($f->fecha_evento)->dayOfWeekIso;

            return $f;
        });

        // Por día de la semana: saturación y multiplicador de precio sugerido.
        $promedioDia = $realizadas->count() / 7;
        $dias = collect(ReporteLocalesService::DIAS)->map(function ($nombre, $d) use ($realizadas, $perdidas, $promedioDia) {
            $hechas = $realizadas->where('dia', $d)->count();
            $perd = $perdidas->where('dia', $d)->count();
            $saturacion = $hechas + $perd > 0 ? $perd / ($hechas + $perd) * 100 : 0;
            // Solo se sube el precio con evidencia suficiente (≥ 10 pedidos ese día); con poca actividad se sugiere promoción.
            $multiplicador = match (true) {
                $hechas + $perd >= 10 && $saturacion >= 15 => 1 + min(0.30, $saturacion / 100 * 0.6),
                $hechas < $promedioDia / 2 => 0.9,
                default => 1.0,
            };

            return [
                'dia' => $nombre, 'iso' => $d, 'realizadas' => $hechas, 'perdidas' => $perd,
                'saturacion' => $saturacion, 'multiplicador' => round($multiplicador, 2),
                'perdido' => $perdidas->where('dia', $d)->sum('mi_parte'),
            ];
        })->values();

        // Precio sugerido por servicio en sus días de mayor y menor demanda.
        $diaAlto = $dias->sortByDesc('multiplicador')->first();
        $diaBajo = $dias->sortBy('multiplicador')->first();
        $precios = $servicios->where('activo', true)->map(fn (Servicio $s) => [
            'servicio' => $s->nombre,
            'forma' => $s->esDeBanda() ? 'Con '.$s->banda->nombre : 'Solista',
            'base' => (float) $s->precio_base,
            'alto' => round((float) $s->precio_base * $diaAlto['multiplicador'] / 5) * 5,
            'bajo' => round((float) $s->precio_base * $diaBajo['multiplicador'] / 5) * 5,
        ])->values();

        // Costo de oportunidad: pedidos perdidos mejor pagados que lo que tenía agendado.
        $conOcupante = $perdidas->filter(fn ($p) => $p->ocupante_parte !== null);
        $mejores = $conOcupante->filter(fn ($p) => $p->mi_parte > $p->ocupante_parte);

        // Próximas fechas "calientes" (días con multiplicador > 1) que todavía tiene libres por la noche.
        $calientes = collect();
        $principal = $servicios->where('activo', true)->where('musico_id', $this->musico->id)->sortByDesc(fn ($s) => $realizadas->where('servicio', $s->tipo->nombre)->count())->first()
            ?? $servicios->where('activo', true)->first();
        for ($d = now()->addDay()->startOfDay(); $d->lte(now()->addDays(60)) && $calientes->count() < 6; $d->addDay()) {
            $mult = $dias->firstWhere('iso', $d->dayOfWeekIso)['multiplicador'];
            if ($mult > 1 && $this->musico->estaDisponible($d->copy()->setTime(19, 0), $d->copy()->setTime(23, 0))) {
                $calientes->push([
                    'fecha' => $d->copy(),
                    'multiplicador' => $mult,
                    'precio' => $principal ? round((float) $principal->precio_base * $mult / 5) * 5 : null,
                ]);
            }
        }

        $meses = $this->meses();
        $porMes = [
            'realizadas' => array_map(fn ($m) => $realizadas->where('mes', $m)->count(), $meses),
            'perdidas' => array_map(fn ($m) => $perdidas->where('mes', $m)->count(), $meses),
        ];

        $ganado = $realizadas->sum('monto_neto');
        $perdido = $perdidas->sum('mi_parte');
        $resumen = [
            'n' => $perdidas->count(),
            'perdido' => $perdido,
            'relativo' => $ganado > 0 ? $perdido / $ganado * 100 : null,
            'por_contratacion' => $perdidas->where('motivo', 'contratacion')->count(),
            'por_bloqueo' => $perdidas->where('motivo', 'bloqueo')->count(),
            'perdido_bloqueo' => $perdidas->where('motivo', 'bloqueo')->sum('mi_parte'),
            'mejores' => $mejores->count(),
            'con_ocupante' => $conOcupante->count(),
            'diferencia_mejores' => $mejores->sum(fn ($p) => $p->mi_parte - $p->ocupante_parte),
        ];

        if ($perdidas->isEmpty()) {
            $conclusion = 'No registraste demanda no atendida en este período: siempre estuviste disponible cuando te buscaron.';
        } else {
            $sat = $dias->sortByDesc('saturacion')->first();
            $conclusion = 'Te buscaron <b>'.$resumen['n'].' veces</b> cuando ya estabas ocupado: dejaste de ganar unos <b>'.dinero($perdido, 0).'</b> ('
                .pct($resumen['relativo'] ?? 0, 0).' de lo que ganaste). El <b>'.mb_strtolower($sat['dia']).'</b> es tu día más saturado: no pudiste atender el '
                .pct($sat['saturacion'], 0).' de los pedidos';
            $conclusion .= $sat['multiplicador'] > 1
                ? ', así que podrías cobrar un '.pct(($sat['multiplicador'] - 1) * 100, 0).' más ese día.'
                : '.';
            if ($resumen['mejores'] > 0) {
                $conclusion .= ' En '.$resumen['mejores'].' de '.$resumen['con_ocupante'].' casos el trabajo perdido pagaba más que el que tenías (en total, '
                    .dinero($resumen['diferencia_mejores'], 0).' más): conviene confirmar las fechas fuertes con anticipo antes de aceptar trabajos pequeños.';
            }
            if ($resumen['por_bloqueo'] > 0) {
                $conclusion .= ' Además, '.$resumen['por_bloqueo'].' pedidos llegaron en días que bloqueaste a mano ('.dinero($resumen['perdido_bloqueo'], 0).').';
            }
        }

        return [
            'resumen' => $resumen, 'dias' => $dias, 'precios' => $precios, 'dia_alto' => $diaAlto, 'dia_bajo' => $diaBajo,
            'calientes' => $calientes, 'principal' => $principal?->nombre, 'meses' => $meses, 'por_mes' => $porMes,
            'ultimas' => $perdidas->sortByDesc('fecha_evento')->take(6)->values(), 'conclusion' => $conclusion,
        ];
    }

    public const FORMACIONES = [1 => 'Solista', 2 => 'Dúo', 3 => 'Trío', 4 => 'Cuarteto', 5 => 'Grupo (5+)'];

    /**
     * (r) ¿Qué formación rinde más? Sobre las contrataciones realizadas del rango en su ciudad (todos los géneros):
     *   precio/h del conjunto = IN_k / horas_k;   ingreso por integrante por hora = IN_k / horas_k / n_integrantes
     * por formación (1, 2, 3, 4, 5+ integrantes), por tipo de evento × formación y para sus propias formaciones.
     * Economía de escala: regresión log-lineal  ln(precio/h) = a + b·n  (mínimos cuadrados)
     *   → cada integrante extra multiplica el precio del conjunto por e^b;  ingreso por integrante estimado = e^(a+b·n) / n.
     */
    public function formaciones(): array
    {
        $filas = DB::table('contrataciones as c')
            ->join('servicios as s', 's.id', '=', 'c.servicio_id')
            ->join('tipos_evento as te', 'te.id', '=', 'c.tipo_evento_id')
            ->leftJoin('bandas as b', 'b.id', '=', 's.banda_id')
            ->leftJoin('musicos as m', 'm.id', '=', 's.musico_id')
            ->leftJoin('locales as l', 'l.id', '=', 'c.local_id')
            ->leftJoin('resenas as re', 're.contratacion_id', '=', 'c.id')
            ->leftJoin('repartos as r', fn ($j) => $j->on('r.contratacion_id', '=', 'c.id')->where('r.musico_id', $this->musico->id))
            ->where('c.estado', EstadoContratacion::Realizada->value)
            ->whereRaw('coalesce(b.ciudad_id, m.ciudad_id) = ?', [$this->musico->ciudad_id])
            ->where('c.fecha_evento', '>=', $this->desde->toDateString())
            ->where('c.fecha_evento', '<', $this->hasta->copy()->addDay()->toDateString())
            ->selectRaw('c.id, c.monto_total, c.comision, c.horas, c.asistentes, l.capacidad, te.nombre as evento, s.banda_id, b.nombre as banda,
                re.puntuacion, r.monto_neto as mi_parte,
                case when s.banda_id is null then 1 else (select count(*) from banda_musico bm where bm.banda_id = s.banda_id) end as integrantes')
            ->get()
            ->map(function ($f) {
                $f->integrantes = max(1, (int) $f->integrantes);
                $f->formacion = min(5, $f->integrantes);
                $f->neto = (float) $f->monto_total - (float) $f->comision;
                $f->horas = max(0.5, (float) $f->horas);
                $f->precio_hora = $f->neto / $f->horas;
                $f->por_integrante_hora = $f->precio_hora / $f->integrantes;
                $f->ocupacion = $f->asistentes !== null && $f->capacidad > 0 ? (int) $f->asistentes / (int) $f->capacidad * 100 : null;

                return $f;
            });

        $resumir = fn (Collection $g) => [
            'n' => $g->count(),
            'precio_hora' => $g->avg('precio_hora'),
            'por_integrante_hora' => $g->avg('por_integrante_hora'),
            'por_integrante_evento' => $g->avg(fn ($f) => $f->neto / $f->integrantes),
            'ocupacion' => ($x = $g->whereNotNull('ocupacion'))->count() ? $x->avg('ocupacion') : null,
            'calificacion' => ($x = $g->whereNotNull('puntuacion'))->count() ? $x->avg('puntuacion') : null,
            'evento_top' => $g->countBy('evento')->sortDesc()->keys()->first(),
        ];

        $porFormacion = collect(self::FORMACIONES)->map(fn ($nombre, $k) => ['formacion' => $k, 'nombre' => $nombre] + $resumir($filas->where('formacion', $k)))
            ->filter(fn ($x) => $x['n'] > 0)->values();

        // Matriz tipo de evento × formación (casilla confiable con al menos 3 contrataciones).
        $eventos = $filas->pluck('evento')->unique()->sort()->values();
        $matriz = $eventos->mapWithKeys(fn ($ev) => [$ev => collect(self::FORMACIONES)->mapWithKeys(function ($nombre, $k) use ($filas, $ev) {
            $g = $filas->where('evento', $ev)->where('formacion', $k);

            return [$k => ['n' => $g->count(), 'por_integrante_hora' => $g->count() ? $g->avg('por_integrante_hora') : null, 'confiable' => $g->count() >= 3]];
        })]);
        $mejorPorEvento = $matriz->map(function ($celdas, $ev) {
            $mejor = collect($celdas)->filter(fn ($c) => $c['confiable'])->sortByDesc('por_integrante_hora');

            return $mejor->isNotEmpty() ? ['formacion' => $mejor->keys()->first(), 'valor' => $mejor->first()['por_integrante_hora']] : null;
        })->filter();

        // Regresión log-lineal: ln(precio/h del conjunto) = a + b·integrantes.
        $x = $filas->pluck('integrantes')->map(fn ($v) => (float) $v);
        $y = $filas->map(fn ($f) => log(max(1, $f->precio_hora)));
        $modelo = null;
        if ($x->unique()->count() >= 2) {
            $mx = $x->avg();
            $my = $y->avg();
            $sxy = $x->keys()->sum(fn ($i) => ($x[$i] - $mx) * ($y[$i] - $my));
            $sxx = $x->sum(fn ($v) => ($v - $mx) ** 2);
            $b = $sxx > 0 ? $sxy / $sxx : 0;
            $a = $my - $b * $mx;
            $sst = $y->sum(fn ($v) => ($v - $my) ** 2);
            $sse = $x->keys()->sum(fn ($i) => ($y[$i] - ($a + $b * $x[$i])) ** 2);
            $modelo = [
                'a' => $a, 'b' => $b,
                'r2' => $sst > 0 ? 1 - $sse / $sst : null,
                'aumento_por_integrante' => (exp($b) - 1) * 100,
                // Solo se predice para los tamaños que existen en los datos (no se extrapola).
                'prediccion' => $filas->pluck('formacion')->unique()->sort()->values()->mapWithKeys(fn ($n) => [$n => [
                    'precio_hora' => exp($a + $b * $n),
                    'por_integrante_hora' => exp($a + $b * $n) / $n,
                ]]),
            ];
        }

        // Sus propias formaciones (su parte real por hora) frente al promedio del mercado del mismo tamaño.
        $mias = $filas->whereNotNull('mi_parte')->groupBy(fn ($f) => $f->banda_id ? 'b'.$f->banda_id : 'solista')
            ->map(function (Collection $g) use ($porFormacion) {
                $f0 = $g->first();
                $mercado = $porFormacion->firstWhere('formacion', $f0->formacion);
                $suHora = $g->avg(fn ($f) => (float) $f->mi_parte / $f->horas);

                return [
                    'nombre' => $f0->banda_id ? $f0->banda : 'Como solista',
                    'frase' => $f0->banda_id ? 'con '.$f0->banda : 'como solista',
                    'formacion' => self::FORMACIONES[$f0->formacion],
                    'integrantes' => $f0->integrantes,
                    'n' => $g->count(),
                    'tu_hora' => $suHora,
                    'mercado_hora' => $mercado['por_integrante_hora'] ?? null,
                    'diferencia' => ($mercado['por_integrante_hora'] ?? 0) > 0 ? ($suHora - $mercado['por_integrante_hora']) / $mercado['por_integrante_hora'] * 100 : null,
                    'evento_top' => $g->countBy('evento')->sortDesc()->keys()->first(),
                ];
            })->sortByDesc('tu_hora')->values();

        // Conclusión
        if ($filas->isEmpty()) {
            $conclusion = 'No hay contrataciones realizadas en tu ciudad en este período.';
        } else {
            $mejor = $porFormacion->sortByDesc('por_integrante_hora')->first();
            $conclusion = 'En '.e($this->musico->ciudad->nombre).', la formación que más le deja a cada integrante es el <b>'.mb_strtolower($mejor['nombre']).'</b> ('
                .dinero($mejor['por_integrante_hora'], 0).' por hora por persona). ';
            if ($modelo && $modelo['prediccion']->count() >= 2) {
                $min = $modelo['prediccion']->keys()->min();
                $max = $modelo['prediccion']->keys()->max();
                $conclusion .= 'Según el modelo, cada integrante extra sube el precio del conjunto un '.pct($modelo['aumento_por_integrante'], 0)
                    .', y la parte de cada uno pasa de '.dinero($modelo['prediccion'][$min]['por_integrante_hora'], 0).'/h ('.mb_strtolower(self::FORMACIONES[$min]).') a '
                    .dinero($modelo['prediccion'][$max]['por_integrante_hora'], 0).'/h ('.mb_strtolower(self::FORMACIONES[$max]).'): '
                    .($modelo['prediccion'][$max]['por_integrante_hora'] > $modelo['prediccion'][$min]['por_integrante_hora']
                        ? 'tocar en grupo compensa repartir.' : 'repartir entre más personas no compensa.').' ';
            }
            $recomendaciones = $mejorPorEvento->map(fn ($m, $ev) => e(mb_strtolower($ev)).': '.mb_strtolower(self::FORMACIONES[$m['formacion']]))->take(5);
            if ($recomendaciones->isNotEmpty()) {
                $conclusion .= 'La formación que más le deja a cada integrante, por evento — '.$recomendaciones->join('; ').'.';
            }
            if ($mias->count() > 1) {
                $conclusion .= ' Tú ganas más por hora <b>'.e($mias->first()['frase']).'</b> ('.dinero($mias->first()['tu_hora'], 0).'/h) que '
                    .e($mias->last()['frase']).' ('.dinero($mias->last()['tu_hora'], 0).'/h).';
            }
        }

        return [
            'por_formacion' => $porFormacion, 'matriz' => $matriz, 'mejor_por_evento' => $mejorPorEvento,
            'modelo' => $modelo, 'mias' => $mias, 'total' => $filas->count(), 'conclusion' => $conclusion,
        ];
    }

    /**
     * (16) Ingresos por día de la semana, por día d (1 = lunes … 7 = domingo):
     *   n_d = contrataciones, I_d = Σ parte neta, P_d = I_d / n_d, H_d = I_d / Σ horas,
     *   Part_d = I_d / I_total × 100.
     *   Mercado: Part_d de los músicos de su mismo género principal y ciudad (sin él),
     *   para comparar en qué días se concentra su trabajo frente al de su grupo.
     */
    public function ingresosPorDiaSemana(): array
    {
        $nombres = self::DIAS;
        $filas = $this->filas();
        $total = $filas->sum('monto_neto');
        $grupos = $filas->groupBy(fn ($f) => Carbon::parse($f->fecha_evento)->dayOfWeekIso);

        // Mercado: mismo género principal y ciudad, sin contar al músico.
        $paresIds = Musico::where('genero_principal_id', $this->musico->genero_principal_id)
            ->where('ciudad_id', $this->musico->ciudad_id)
            ->where('id', '!=', $this->musico->id)
            ->pluck('id');
        $mercadoFilas = $this->consultaBase()->whereIn('r.musico_id', $paresIds)->get(['c.fecha_evento', 'r.monto_neto']);
        $mercadoTotal = (float) $mercadoFilas->sum('monto_neto');
        $mercado = $mercadoFilas->groupBy(fn ($f) => Carbon::parse($f->fecha_evento)->dayOfWeekIso)
            ->map(fn ($g) => (float) $g->sum('monto_neto'));

        $dias = collect($nombres)->map(function ($nombre, $num) use ($grupos, $total, $mercado, $mercadoTotal) {
            /** @var Collection $g */
            $g = $grupos->get($num, collect());
            $ingreso = (float) $g->sum('monto_neto');
            $horas = (float) $g->sum('horas');

            return [
                'num' => $num,
                'dia' => $nombre,
                'cantidad' => $g->count(),
                'ingreso' => $ingreso,
                'promedio' => $g->count() ? $ingreso / $g->count() : 0.0,
                'por_hora' => $horas > 0 ? $ingreso / $horas : 0.0,
                'participacion' => $total > 0 ? $ingreso / $total * 100 : 0.0,
                'mercado' => $mercadoTotal > 0 ? ($mercado[$num] ?? 0) / $mercadoTotal * 100 : 0.0,
                'fin_de_semana' => $num >= 5,
            ];
        })->values();

        $conclusion = 'No hay contrataciones realizadas en el rango seleccionado.';
        if ($total > 0) {
            $mejor = $dias->sortByDesc('ingreso')->first();
            $mejorHora = $dias->where('cantidad', '>', 0)->sortByDesc('por_hora')->first();
            $finde = $dias->where('fin_de_semana', true)->sum('participacion');
            $conclusion = 'Tu mejor día es el <b>'.mb_strtolower($mejor['dia']).'</b>: '.dinero($mejor['ingreso'])
                .' ('.pct($mejor['participacion'], 0).' de tus ingresos). '
                .'De viernes a domingo generas el <b>'.pct($finde, 0).'</b> de lo que ganas';

            if ($mercadoTotal > 0) {
                $findeMercado = $dias->where('fin_de_semana', true)->sum('mercado');
                $conclusion .= ', frente al '.pct($findeMercado, 0).' de los músicos de tu género en tu ciudad';
            }
            $conclusion .= '. ';

            if ($mejorHora['dia'] !== $mejor['dia']) {
                $conclusion .= 'Por hora trabajada, el día que mejor paga es el <b>'.mb_strtolower($mejorHora['dia']).'</b> ('.dinero($mejorHora['por_hora']).'/h).';
            } else {
                $conclusion .= 'Además es el día que mejor paga por hora ('.dinero($mejorHora['por_hora']).'/h).';
            }

            // Oportunidad: el día entre semana donde el mercado trabaja más que él.
            $hueco = $dias->where('fin_de_semana', false)->map(fn ($d) => $d + ['brecha' => $d['mercado'] - $d['participacion']])
                ->sortByDesc('brecha')->first();
            if ($mercadoTotal > 0 && $hueco['brecha'] >= 5) {
                $conclusion .= ' Oportunidad: tu grupo hace el '.pct($hueco['mercado'], 0).' de su trabajo los <b>'.mb_strtolower($hueco['dia']).'</b> y tú solo el '
                    .pct($hueco['participacion'], 0).'; ofrecer disponibilidad ese día puede sumarte contrataciones.';
            }
        }

        return compact('dias', 'total', 'conclusion');
    }

    private function conclusionTocados(Collection $tocados, string $genero, string $ciudad): string
    {
        if ($tocados->isEmpty()) {
            return 'En este período no tocaste en locales registrados de '.e($ciudad).'. En la sección <b>Locales</b> puedes ver tu % de match con cada uno.';
        }

        $masVeces = $tocados->first();
        $mejorPago = $tocados->sortByDesc('pago_promedio')->first();
        $texto = 'Tocaste en '.$tocados->count().' '.($tocados->count() === 1 ? 'local' : 'locales').' de '.e($ciudad).'. Donde más tocas es <b>'.e($masVeces['local']).'</b> ('
            .$masVeces['mis_veces'].' '.($masVeces['mis_veces'] === 1 ? 'vez' : 'veces').', '.pct($masVeces['participacion'], 0).' de su música es '.e(mb_strtolower($genero)).')';
        $texto .= $mejorPago['id'] !== $masVeces['id']
            ? ' y donde mejor se paga es <b>'.e($mejorPago['local']).'</b> ('.dinero($mejorPago['pago_promedio'], 0).' por evento).'
            : ', y también es donde mejor se paga ('.dinero($mejorPago['pago_promedio'], 0).' por evento).';

        return $texto.' Para descubrir locales nuevos con tu % de match, entra a <b>Locales</b>.';
    }

    /**
     * Perfil musical: % de cada género en las últimas $n tocadas realizadas del músico (como solista y con sus bandas).
     *
     * @return array{0: Collection<string, float>, 1: int} [género => proporción 0..1, cantidad de tocadas usadas]
     */
    public static function perfilUltimasTocadas(Musico $musico, Carbon $hasta, int $n = 20): array
    {
        $ultimas = DB::table('repartos as r')
            ->join('contrataciones as c', 'c.id', '=', 'r.contratacion_id')
            ->join('servicios as s', 's.id', '=', 'c.servicio_id')
            ->leftJoin('bandas as b', 'b.id', '=', 's.banda_id')
            ->leftJoin('musicos as m', 'm.id', '=', 's.musico_id')
            ->join('generos as g', 'g.id', '=', DB::raw('coalesce(b.genero_id, m.genero_principal_id)'))
            ->where('r.musico_id', $musico->id)
            ->where('c.estado', EstadoContratacion::Realizada->value)
            ->where('c.fecha_evento', '<', $hasta->copy()->addDay()->toDateString())
            ->orderByDesc('c.fecha_evento')
            ->limit($n)
            ->pluck('g.nombre');

        return [$ultimas->countBy()->map(fn ($x) => $x / max(1, $ultimas->count()))->sortDesc(), $ultimas->count()];
    }

    /**
     * Match entre el perfil del músico y un local, a partir de las tocadas del local (cada una con ->genero y ->ocupacion):
     *   afinidad = Σ_g min(P_g, Q_g) × 100, éxito = ocupación del local con esos géneros (50 % sin datos),
     *   match = 70 % · afinidad + 30 % · éxito.
     *
     * @param  Collection<string, float>  $perfil
     * @param  Collection<int, object>  $tocadasLocal
     */
    public static function calcularMatch(Collection $perfil, Collection $tocadasLocal): array
    {
        $n = $tocadasLocal->count();
        $mezcla = $tocadasLocal->countBy('genero');
        $afinidad = $n ? $perfil->map(fn ($p, $genero) => min($p, ($mezcla[$genero] ?? 0) / $n))->sum() : 0.0;

        $conAforo = $tocadasLocal->whereIn('genero', $perfil->keys())->whereNotNull('ocupacion');
        $conAforo = $conAforo->isNotEmpty() ? $conAforo : $tocadasLocal->whereNotNull('ocupacion');
        $exito = $conAforo->isNotEmpty() ? $conAforo->avg('ocupacion') : 50.0;

        return ['afinidad' => $afinidad * 100, 'exito' => $exito, 'match' => (int) round(70 * $afinidad + 0.30 * $exito)];
    }

    /** Percentil por interpolación lineal. */
    public static function percentil(array $valores, float $p): float
    {
        if ($valores === []) {
            return 0.0;
        }
        sort($valores);
        $pos = (count($valores) - 1) * $p / 100;
        $inf = (int) floor($pos);
        $sup = (int) ceil($pos);

        return $valores[$inf] + ($valores[$sup] - $valores[$inf]) * ($pos - $inf);
    }
}
