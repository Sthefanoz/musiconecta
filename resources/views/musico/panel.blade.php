@extends('layouts.app')
@section('title', 'Mi panel')

@php
    $etiquetas = array_map('mes_corto', $mesServicio['meses']);

    $cfgMesServicio = [
        'type' => 'bar',
        'data' => ['labels' => $etiquetas, 'datasets' => array_map(fn ($s) => ['label' => $s['servicio'], 'data' => $s['valores']], $mesServicio['series'])],
        'options' => ['scales' => ['x' => ['stacked' => true], 'y' => ['stacked' => true, 'beginAtZero' => true]]],
    ];
    $cfgConteoServicio = [
        'type' => 'bar',
        'data' => [
            'labels' => $mesServicio['porServicio']->pluck('servicio')->all(),
            'datasets' => [['label' => 'Contrataciones', 'data' => $mesServicio['porServicio']->pluck('cantidad')->all(),
                'backgroundColor' => array_slice(['#5b4fd8', '#0ea5e9', '#16a34a', '#f59e0b', '#db2777', '#64748b'], 0, max(1, $mesServicio['porServicio']->count()))]],
        ],
        'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]],
    ];
    $cfgFormas = [
        'type' => 'bar',
        'data' => ['labels' => $etiquetas, 'datasets' => $formas['formas']->map(fn ($f) => ['label' => $f['nombre'], 'data' => $f['valores']])->all()],
        'options' => ['scales' => ['y' => ['beginAtZero' => true]]],
    ];
    $cfgEstilos = [
        'type' => 'bar',
        'data' => ['labels' => $repertorio['estilos']->keys()->all(), 'datasets' => [['label' => 'Ingreso atribuido', 'data' => $repertorio['estilos']->values()->all()]]],
        'options' => ['indexAxis' => 'y', 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['beginAtZero' => true]]],
    ];
    $cfgEventos = [
        'type' => 'doughnut',
        'data' => ['labels' => $eventos['tipos']->pluck('tipo')->all(), 'datasets' => [['label' => 'Ingresos', 'data' => $eventos['tipos']->pluck('ingreso')->map(fn ($v) => round($v, 2))->all()]]],
        'options' => ['cutout' => '50%', 'plugins' => ['legend' => ['position' => 'right']]],
    ];
    $cfgGenero = [
        'type' => 'line',
        'data' => ['labels' => $etiquetas, 'datasets' => [
            ['label' => 'Tú', 'data' => $genero['serie']['yo'], 'borderColor' => '#5b4fd8', 'backgroundColor' => '#5b4fd8', 'tension' => 0.35, 'borderWidth' => 3],
            ['label' => 'Promedio del género', 'data' => $genero['serie']['promedio'], 'borderColor' => '#94a3b8', 'backgroundColor' => '#94a3b8', 'borderDash' => [6, 4], 'pointRadius' => 0, 'tension' => 0.35],
            ['label' => 'Percentil 75', 'data' => $genero['serie']['p75'], 'borderColor' => '#f59e0b', 'backgroundColor' => '#f59e0b', 'borderDash' => [2, 3], 'pointRadius' => 0, 'tension' => 0.35],
        ]],
        'options' => ['scales' => ['y' => ['beginAtZero' => true]]],
    ];
    $cfgLocalesMes = [
        'type' => 'bar',
        'data' => ['labels' => $etiquetas, 'datasets' => array_map(fn ($s) => ['label' => $s['genero'], 'data' => $s['valores']], $locales['series'])],
        'options' => ['scales' => ['x' => ['stacked' => true], 'y' => ['stacked' => true, 'beginAtZero' => true, 'ticks' => ['precision' => 0]]]],
    ];
    $cfgMezcla = [
        'type' => 'bar',
        'data' => ['labels' => $locales['mezcla']['locales'], 'datasets' => array_map(fn ($s) => ['label' => $s['genero'], 'data' => $s['valores']], $locales['mezcla']['series'])],
        'options' => ['indexAxis' => 'y', 'scales' => ['x' => ['stacked' => true, 'max' => 100], 'y' => ['stacked' => true]]],
    ];
    $cfgOcupacionGenero = [
        'type' => 'bar',
        'data' => [
            'labels' => $exito['por_genero']->pluck('genero')->all(),
            'datasets' => [[
                'label' => 'Ocupación promedio (%)',
                'data' => $exito['por_genero']->map(fn ($g) => round($g['ocupacion'], 1))->all(),
                'backgroundColor' => $exito['por_genero']->map(fn ($g) => $g['es_mio'] ? '#5b4fd8' : '#cbd5e1')->all(),
            ]],
        ],
        'options' => ['indexAxis' => 'y', 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['beginAtZero' => true, 'max' => 100]]],
    ];
    $cfgOcupacionMes = [
        'type' => 'line',
        'data' => ['labels' => $etiquetas, 'datasets' => [
            ['label' => 'Tus tocadas', 'data' => $exito['serie']['yo'], 'borderColor' => '#5b4fd8', 'backgroundColor' => '#5b4fd8', 'tension' => 0.3, 'borderWidth' => 3, 'spanGaps' => true],
            ['label' => 'Tu género', 'data' => $exito['serie']['genero'], 'borderColor' => '#f59e0b', 'backgroundColor' => '#f59e0b', 'borderDash' => [2, 3], 'pointRadius' => 0, 'tension' => 0.3, 'spanGaps' => true],
            ['label' => 'Todos los géneros', 'data' => $exito['serie']['general'], 'borderColor' => '#94a3b8', 'backgroundColor' => '#94a3b8', 'borderDash' => [6, 4], 'pointRadius' => 0, 'tension' => 0.3, 'spanGaps' => true],
        ]],
        'options' => ['scales' => ['y' => ['beginAtZero' => true, 'max' => 100]]],
    ];
@endphp

@section('content')
<h1 class="titulo">Mi panel</h1>
<p class="subtitulo">Comparativas de tu trabajo como músico · {{ $musico->generoPrincipal->nombre }} · {{ $musico->ciudad->nombre }}</p>

<nav class="mt-6 flex flex-wrap gap-8 border-b border-slate-200">
    <a href="#ingresos" class="tab tab-activa">Ingresos</a>
    <a href="#formas" class="tab">Solista vs. banda</a>
    <a href="#repertorio" class="tab">Repertorio</a>
    <a href="#eventos" class="tab">Tipo de evento</a>
    <a href="#genero" class="tab">Mi género</a>
    <a href="#locales" class="tab">Dónde has tocado</a>
    <a href="#exito" class="tab">Éxito de tocadas</a>
    <a href="#precios" class="tab">Precios</a>
    <a href="#temporada" class="tab">Temporada</a>
    <a href="#aceptacion" class="tab">Aceptación</a>
    <a href="#clientes" class="tab">Clientes</a>
    <a href="#reputacion" class="tab">Reputación</a>
    <a href="#proyeccion" class="tab">Proyección</a>
    <a href="#demanda" class="tab">Demanda perdida</a>
    <a href="#formaciones" class="tab">Formaciones</a>
    <a href="#dias" class="tab">Día de la semana</a>
</nav>

<form method="GET" class="mt-6 flex flex-wrap items-end gap-4">
    <div><label class="label">Desde</label><input class="input" type="date" name="desde" value="{{ $desde->toDateString() }}"></div>
    <div><label class="label">Hasta</label><input class="input" type="date" name="hasta" value="{{ $hasta->toDateString() }}"></div>
    <button class="btn btn-primary">Aplicar</button>
    <a href="{{ route('musico.panel') }}" class="btn btn-light">Últimos 12 meses</a>
    <div class="ml-auto flex gap-2">
        <a href="{{ route('musico.panel.csv', ['desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()]) }}" class="btn btn-light">⬇ Mis ingresos (Excel)</a>
        <a href="{{ route('musico.panel.pdf', ['desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()]) }}" class="btn btn-light">⬇ Reporte PDF</a>
    </div>
</form>

{{-- Indicadores --}}
<div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="card">
        <p class="text-sm text-slate-500">Ingreso neto · {{ mes_corto($kpi['mes']) }}</p>
        <p class="mt-1 text-3xl font-bold">{{ dinero($kpi['ingreso_mes']) }}</p>
        @if ($kpi['variacion'] !== null)
            <p class="mt-1 text-sm {{ $kpi['variacion'] >= 0 ? 'text-green-600' : 'text-red-600' }}">{{ $kpi['variacion'] >= 0 ? '▲' : '▼' }} {{ pct(abs($kpi['variacion'])) }} vs mes anterior</p>
        @else
            <p class="mt-1 text-sm text-slate-400">Sin ingresos el mes anterior</p>
        @endif
    </div>
    <div class="card">
        <p class="text-sm text-slate-500">Contrataciones · {{ mes_corto($kpi['mes']) }}</p>
        <p class="mt-1 text-3xl font-bold">{{ $kpi['contrataciones_mes'] }}</p>
        <p class="mt-1 text-sm text-slate-500">realizadas</p>
    </div>
    <div class="card">
        <p class="text-sm text-slate-500">Calificación promedio</p>
        <p class="mt-1 text-3xl font-bold">{{ $kpi['calificacion'] ? number_format($kpi['calificacion'], 1, ',', '.').' ★' : '—' }}</p>
        <p class="mt-1 text-sm text-slate-500">{{ $kpi['resenas'] }} reseñas</p>
    </div>
    <div class="card">
        <p class="text-sm text-slate-500">Posición en tu género</p>
        <p class="mt-1 text-3xl font-bold">{{ $genero['posicion'] !== null ? 'Percentil '.round($genero['posicion']) : '—' }}</p>
        <p class="mt-1 text-sm text-slate-500">{{ $genero['genero'] }} · {{ $genero['ciudad'] }}</p>
    </div>
</div>

{{-- 1 · Ingresos por mes y servicio --}}
<section id="ingresos" class="mt-6 grid scroll-mt-6 gap-6 lg:grid-cols-5">
    <div class="card lg:col-span-3">
        <h2 class="text-xl font-bold">1 · Ingresos por mes y servicio</h2>
        <div class="mt-4 h-80"><canvas data-chart="{{ json_encode($cfgMesServicio) }}" data-money="y"></canvas></div>
        <div class="conclusion">{!! $mesServicio['conclusion'] !!}</div>
    </div>
    <div class="card lg:col-span-2">
        <h2 class="text-xl font-bold">Contrataciones por servicio</h2>
        <div class="mt-4 h-80"><canvas data-chart="{{ json_encode($cfgConteoServicio) }}"></canvas></div>
        @if ($mesServicio['conclusionServicios'])<div class="conclusion">{!! $mesServicio['conclusionServicios'] !!}</div>@endif
    </div>
</section>

{{-- 2 · Solista vs. banda --}}
<section id="formas" class="card mt-6 scroll-mt-6">
    <h2 class="text-xl font-bold">2 · Solista vs. banda</h2>
    <p class="subtitulo">Lo que ganaste en cada forma de trabajo (tu parte, después de la comisión de la plataforma).</p>
    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($formas['formas'] as $f)
            <div class="rounded-xl border border-slate-200 p-5">
                <p class="text-sm text-slate-500">{{ $f['nombre'] }} · {{ $f['detalle'] }}</p>
                <p class="mt-1 text-3xl font-bold">{{ dinero($f['total']) }}</p>
                <p class="mt-1 text-sm">{{ $f['n'] }} contrataciones · {{ dinero($f['promedio']) }} por contratación · {{ dinero($f['por_hora']) }} por hora</p>
            </div>
        @endforeach
    </div>
    @if ($formas['formas']->isNotEmpty())
        <div class="mt-6 h-80"><canvas data-chart="{{ json_encode($cfgFormas) }}" data-money="y"></canvas></div>
    @endif
    <div class="conclusion">{!! $formas['conclusion'] !!}</div>
</section>

{{-- 3 · Repertorio solicitado --}}
<section id="repertorio" class="card mt-6 scroll-mt-6">
    <h2 class="text-xl font-bold">3 · Repertorio solicitado</h2>
    <div class="mt-4 grid gap-6 lg:grid-cols-2">
        <div>
            <p class="text-slate-500">Ingreso atribuido a cada estilo según las canciones que pidieron los clientes.</p>
            <div class="mt-4 h-72"><canvas data-chart="{{ json_encode($cfgEstilos) }}" data-money="x"></canvas></div>
        </div>
        <div>
            <p class="text-slate-500">Canciones más solicitadas</p>
            <table class="tabla mt-2">
                <thead><tr><th>Canción</th><th>Estilo</th><th class="text-right">Pedidos</th><th>En tu repertorio</th></tr></thead>
                <tbody>
                @forelse ($repertorio['ranking'] as $c)
                    <tr>
                        <td>{{ $c['titulo'] }}</td>
                        <td>{{ $c['estilo'] }}</td>
                        <td class="text-right">{{ $c['pedidos'] }}</td>
                        <td><span class="badge {{ $c['en_repertorio'] ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">{{ $c['en_repertorio'] ? 'Sí' : 'No' }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-6 text-center text-slate-500">Sin datos.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if ($repertorio['sin_pedir']->isNotEmpty())
        <div class="mt-4 rounded-lg bg-slate-50 p-4 text-sm">
            <span class="font-semibold">Canciones de tu repertorio que nadie pidió en el período:</span>
            @foreach ($repertorio['sin_pedir'] as $cs)
                <span class="badge ml-1 bg-slate-200 text-slate-700">{{ $cs->titulo }} · {{ $cs->genero->nombre }}</span>
            @endforeach
            <span class="block text-xs text-slate-500">Puedes reemplazarlas por las que te piden y no tienes.</span>
        </div>
    @endif
    <div class="conclusion">{!! $repertorio['conclusion'] !!}</div>
</section>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    {{-- 4 · Ingresos por tipo de evento --}}
    <section id="eventos" class="card scroll-mt-6">
        <h2 class="text-xl font-bold">4 · Ingresos por tipo de evento</h2>
        @if ($eventos['tipos']->isNotEmpty())
            <div class="mt-4 h-64"><canvas data-chart="{{ json_encode($cfgEventos) }}" data-money="value"></canvas></div>
        @endif
        <table class="tabla mt-4">
            <thead><tr><th>Tipo de evento</th><th class="text-right">Contrataciones</th><th class="text-right">Ingresos</th><th class="text-right">Promedio</th><th class="text-right">Part.</th></tr></thead>
            <tbody>
            @forelse ($eventos['tipos'] as $t)
                <tr>
                    <td>{{ $t['tipo'] }}</td>
                    <td class="text-right">{{ $t['cantidad'] }}</td>
                    <td class="text-right">{{ dinero($t['ingreso']) }}</td>
                    <td class="text-right">{{ dinero($t['promedio']) }}</td>
                    <td class="text-right">{{ pct($t['participacion'], 0) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-slate-500">Sin datos.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="conclusion">{!! $eventos['conclusion'] !!}</div>
    </section>

    {{-- 5 · Tú vs. tu género --}}
    <section id="genero" class="card scroll-mt-6">
        <h2 class="text-xl font-bold">5 · Tú vs. tu género</h2>
        <p class="subtitulo">Ingreso neto mensual frente al promedio y al percentil 75 de los {{ $genero['n'] }} músicos de {{ mb_strtolower($genero['genero']) }} en {{ $genero['ciudad'] }}.</p>
        <div class="mt-4 h-72"><canvas data-chart="{{ json_encode($cfgGenero) }}" data-money="y"></canvas></div>

        @if ($genero['posicion'] !== null)
            <p class="mt-4 text-sm text-slate-600">Tu posición (percentil {{ round($genero['posicion']) }}): ganas más que {{ $genero['menosQueYo'] }} de {{ $genero['n'] - 1 }} músicos de tu género</p>
            <div class="mt-2 h-2.5 w-full rounded-full bg-slate-200"><div class="h-2.5 rounded-full bg-marca-600" style="width: {{ round($genero['posicion']) }}%"></div></div>
            <dl class="mt-4 grid grid-cols-3 gap-3 text-center text-sm">
                <div class="rounded-lg bg-slate-50 p-2"><dt class="text-slate-500">Tú</dt><dd class="font-bold">{{ dinero($genero['yo']) }}</dd></div>
                <div class="rounded-lg bg-slate-50 p-2"><dt class="text-slate-500">Promedio</dt><dd class="font-bold">{{ dinero($genero['promedio']) }}</dd></div>
                <div class="rounded-lg bg-slate-50 p-2"><dt class="text-slate-500">Percentil 75</dt><dd class="font-bold">{{ dinero($genero['p75']) }}</dd></div>
            </dl>
        @endif
        <div class="conclusion">{!! $genero['conclusion'] !!}</div>
    </section>
</div>

{{-- 6 · Dónde tocar --}}
<section id="locales" class="card mt-6 scroll-mt-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold">6 · Dónde has tocado</h2>
            <p class="subtitulo">Los locales de {{ $locales['ciudad'] }} donde tocaste en el período y qué géneros suenan en ellos.</p>
        </div>
        <a href="{{ route('musico.locales') }}" class="btn btn-light btn-sm">Ver tu % de match con otros locales →</a>
    </div>

    @if ($locales['tocados']->isNotEmpty())
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <div>
                <p class="text-slate-500">Géneros tocados en los locales, por mes</p>
                <div class="mt-3 h-72"><canvas data-chart="{{ json_encode($cfgLocalesMes) }}"></canvas></div>
            </div>
            <div>
                <p class="text-slate-500">Mezcla de géneros en los locales donde tocaste (% de sus contrataciones)</p>
                <div class="mt-3 h-72"><canvas data-chart="{{ json_encode($cfgMezcla) }}"></canvas></div>
            </div>
        </div>

        <table class="tabla mt-6">
            <thead><tr><th>Local</th><th class="text-right">Veces que tocaste</th><th>Tipo</th><th class="text-right">Aforo</th><th>Género que más suena</th><th class="text-right">Contrat.</th><th class="text-right">De tu género</th><th class="text-right">% de tu género</th><th class="text-right">Pago prom.</th><th class="text-right">Tendencia</th></tr></thead>
            <tbody>
            @foreach ($locales['tocados'] as $l)
                <tr>
                    <td class="font-medium">{{ $l['local'] }}</td>
                    <td class="text-right font-semibold">{{ $l['mis_veces'] }}</td>
                    <td>{{ $l['tipo'] }}</td>
                    <td class="text-right">{{ $l['aforo'] }}</td>
                    <td>{{ $l['genero_dominante'] }}</td>
                    <td class="text-right">{{ $l['total'] }}</td>
                    <td class="text-right">{{ $l['mi_genero'] }}</td>
                    <td class="text-right">{{ pct($l['participacion'], 0) }}</td>
                    <td class="text-right">{{ dinero($l['pago_promedio'], 0) }}</td>
                    <td class="text-right {{ $l['tendencia'] > 0 ? 'text-green-600' : ($l['tendencia'] < 0 ? 'text-red-600' : 'text-slate-400') }}">
                        {{ $l['tendencia'] > 0 ? '▲ +'.$l['tendencia'] : ($l['tendencia'] < 0 ? '▼ '.$l['tendencia'] : '—') }}
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="mt-2 text-xs text-slate-400">Tendencia: contrataciones de tu género en los últimos 3 meses del período frente a los 3 anteriores.</p>
    @endif
    <div class="conclusion">{!! $locales['conclusion_tocados'] !!}</div>
</section>

{{-- 7 · Éxito de las tocadas --}}
<section id="exito" class="card mt-6 scroll-mt-6">
    <h2 class="text-xl font-bold">7 · Éxito de las tocadas</h2>
    <p class="subtitulo">Cuántas personas asistieron frente a cuántas caben en el local (ocupación = asistentes ÷ capacidad), comparado por género en {{ $exito['ciudad'] }}.</p>

    @if ($exito['general']['n'] > 0)
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            @foreach ([['Tus tocadas', $exito['yo']], ['Tu género · '.$exito['genero'], $exito['genero_resumen']], ['Todos los géneros', $exito['general']]] as [$titulo, $d])
                <div class="rounded-xl border border-slate-200 p-5">
                    <p class="text-sm text-slate-500">{{ $titulo }}</p>
                    <p class="mt-1 text-3xl font-bold">{{ $d['ocupacion'] !== null ? pct($d['ocupacion'], 0) : '—' }}</p>
                    <p class="mt-1 text-sm">
                        @if ($d['n'] > 0)
                            {{ round($d['asistentes']) }} personas en promedio · {{ $d['n'] }} tocadas · {{ pct($d['llenos'], 0) }} con lleno (≥ 90 %)
                        @else
                            Sin tocadas con asistencia registrada
                        @endif
                    </p>
                </div>
            @endforeach
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <div>
                <p class="text-slate-500">Ocupación promedio por género (tu género resaltado)</p>
                <div class="mt-3 h-72"><canvas data-chart="{{ json_encode($cfgOcupacionGenero) }}"></canvas></div>
            </div>
            <div>
                <p class="text-slate-500">Ocupación por mes (%)</p>
                <div class="mt-3 h-72"><canvas data-chart="{{ json_encode($cfgOcupacionMes) }}"></canvas></div>
            </div>
        </div>

        <table class="tabla mt-6">
            <thead><tr><th>Local donde tocaste</th><th class="text-right">Aforo</th><th class="text-right">Tus tocadas</th><th class="text-right">Tu ocupación</th><th class="text-right">Ocupación del local</th><th class="text-right">Tu género ahí</th><th>Género que más llena</th></tr></thead>
            <tbody>
            @forelse ($exito['por_local']->where('mis_tocadas', '>', 0)->sortByDesc('mis_tocadas') as $l)
                <tr>
                    <td class="font-medium">{{ $l['local'] }}</td>
                    <td class="text-right">{{ $l['capacidad'] }}</td>
                    <td class="text-right font-semibold">{{ $l['mis_tocadas'] }}</td>
                    <td class="text-right font-medium">
                        <span class="{{ $l['mi_ocupacion'] >= $l['ocupacion'] ? 'text-green-600' : 'text-red-600' }}">{{ pct($l['mi_ocupacion'], 0) }}</span>
                        <span class="text-xs font-normal text-slate-400">({{ round($l['mis_asistentes']) }}/{{ $l['capacidad'] }})</span>
                    </td>
                    <td class="text-right">{{ pct($l['ocupacion'], 0) }}</td>
                    <td class="text-right">{{ $l['ocupacion_genero'] !== null ? pct($l['ocupacion_genero'], 0) : '—' }}</td>
                    <td>{{ $l['mejor_genero'] }} <span class="text-slate-400">· {{ pct($l['mejor_ocupacion'], 0) }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-slate-500">No tienes tocadas con asistencia registrada en este período.</td></tr>
            @endforelse
            </tbody>
        </table>
        <p class="mt-2 text-xs text-slate-400">Tu ocupación en verde si superas el promedio del local, en rojo si estás por debajo.</p>
    @endif
    <div class="conclusion">{!! $exito['conclusion'] !!}</div>
</section>

{{-- 8 · Tu precio vs. el mercado --}}
@php
    $conMercado = $precios['items']->whereNotNull('promedio')->values();
    $cfgPrecios = [
        'type' => 'bar',
        'data' => [
            'labels' => $conMercado->map(fn ($i) => $i['servicio'].' · '.$i['forma'])->all(),
            'datasets' => [
                ['label' => 'Tu precio por hora', 'data' => $conMercado->map(fn ($i) => round($i['precio_hora'], 2))->all(), 'backgroundColor' => '#5b4fd8'],
                ['label' => 'Promedio del mercado', 'data' => $conMercado->map(fn ($i) => round($i['promedio'], 2))->all(), 'backgroundColor' => '#94a3b8'],
                ['label' => 'Máximo del mercado', 'data' => $conMercado->map(fn ($i) => round($i['maximo'], 2))->all(), 'backgroundColor' => '#e2e8f0'],
            ],
        ],
        'options' => ['scales' => ['y' => ['beginAtZero' => true]]],
    ];
    $etiquetaRecomendacion = [
        'subir' => 'bg-green-100 text-green-700', 'justificado' => 'bg-green-100 text-green-700', 'competitivo' => 'bg-slate-200 text-slate-600',
        'bajar' => 'bg-red-100 text-red-700', 'revisar' => 'bg-amber-100 text-amber-800', 'sin_mercado' => 'bg-slate-100 text-slate-500',
    ];
@endphp
<section id="precios" class="card mt-6 scroll-mt-6">
    <h2 class="text-xl font-bold">8 · Tu precio vs. el mercado</h2>
    <p class="subtitulo">Tu precio por hora en cada servicio frente a los servicios del mismo tipo, del mismo género y de tu ciudad (solistas con solistas, bandas con bandas), y cuánto te contratan.</p>

    @if ($conMercado->isNotEmpty())
        <div class="mt-4 h-72"><canvas data-chart="{{ json_encode($cfgPrecios) }}" data-money="y"></canvas></div>
    @endif

    <table class="tabla mt-6">
        <thead><tr><th>Servicio</th><th>Cómo</th><th class="text-right">Tu precio/h</th><th class="text-right">Promedio</th><th class="text-right">Rango del mercado</th><th class="text-right">Diferencia</th><th class="text-right">Más baratos que tú</th><th class="text-right">Tus contrat.</th><th class="text-right">Prom. mercado</th><th>Recomendación</th></tr></thead>
        <tbody>
        @foreach ($precios['items'] as $i)
            <tr>
                <td class="font-medium">{{ $i['servicio'] }} <span class="block text-xs text-slate-400">{{ $i['tipo'] }} · {{ $i['genero'] }}</span></td>
                <td>{{ $i['forma'] }}</td>
                <td class="text-right font-semibold">{{ dinero($i['precio_hora'], 0) }}</td>
                <td class="text-right">{{ $i['promedio'] !== null ? dinero($i['promedio'], 0) : '—' }}</td>
                <td class="text-right">{{ $i['minimo'] !== null ? dinero($i['minimo'], 0).' – '.dinero($i['maximo'], 0) : '—' }} <span class="block text-xs text-slate-400">{{ $i['competidores'] }} servicios</span></td>
                <td class="text-right {{ $i['diferencia'] === null || abs($i['diferencia']) < 1 ? 'text-slate-500' : ($i['diferencia'] < 0 ? 'text-sky-700' : 'text-amber-700') }}">
                    {{ $i['diferencia'] !== null ? ($i['diferencia'] > 0 ? '+' : '').pct($i['diferencia'], 0) : '—' }}
                </td>
                <td class="text-right">{{ $i['posicion'] !== null ? pct($i['posicion'], 0) : '—' }}</td>
                <td class="text-right">{{ $i['demanda'] }}</td>
                <td class="text-right">{{ $i['demanda_mercado'] !== null ? number_format($i['demanda_mercado'], 1, ',', '.') : '—' }}</td>
                <td><span class="badge {{ $etiquetaRecomendacion[$i['recomendacion']['clave']] }}">{{ $i['recomendacion']['texto'] }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p class="mt-2 text-xs text-slate-400">Precio por hora = precio base ÷ duración. Diferencia = (tu precio − promedio) ÷ promedio. Contrataciones realizadas en el período.</p>
    <div class="conclusion">{!! $precios['conclusion'] !!}</div>
</section>

{{-- 9 · Temporada alta y baja --}}
@php
    $etiquetasTemp = array_map('mes_corto', $temporada['meses']);
    $cfgTemporada = [
        'type' => 'line',
        'data' => ['labels' => $etiquetasTemp, 'datasets' => [
            ['label' => 'Mercado de tu género', 'data' => $temporada['mercadoTotal']['indice'], 'borderColor' => '#94a3b8', 'backgroundColor' => '#94a3b8', 'borderDash' => [6, 4], 'tension' => 0.3],
            ['label' => 'Tú', 'data' => $temporada['mio']['indice'], 'borderColor' => '#5b4fd8', 'backgroundColor' => '#5b4fd8', 'borderWidth' => 3, 'tension' => 0.3],
        ]],
        'options' => ['scales' => ['y' => ['beginAtZero' => true]]],
    ];
    $colorIndice = fn ($i) => $i >= 1.25 ? 'bg-green-100 text-green-800 font-semibold' : ($i <= 0.75 ? 'bg-red-50 text-red-700' : 'text-slate-600');
@endphp
<section id="temporada" class="card mt-6 scroll-mt-6">
    <h2 class="text-xl font-bold">9 · Temporada alta y baja</h2>
    <p class="subtitulo">Índice estacional = contrataciones del mes ÷ promedio mensual. 1 = un mes normal; 1,5 = 50 % más de lo habitual. Mercado: tu género en {{ $musico->ciudad->nombre }}.</p>

    <div class="mt-4 h-64"><canvas data-chart="{{ json_encode($cfgTemporada) }}"></canvas></div>

    <div class="mt-6 overflow-x-auto">
        <table class="tabla">
            <thead><tr><th>Tipo de evento</th>@foreach ($etiquetasTemp as $e)<th class="text-center">{{ $e }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($temporada['tipos'] as $t)
                <tr>
                    <td class="font-medium whitespace-nowrap">{{ $t['tipo'] }}</td>
                    @foreach ($t['indice'] as $k => $ind)
                        <td class="text-center {{ $colorIndice($ind) }}" title="{{ $t['conteo'][$k] }} contrataciones">{{ number_format($ind, 1, ',', '.') }}</td>
                    @endforeach
                </tr>
            @endforeach
            <tr class="border-t-2 border-slate-200">
                <td class="font-semibold">Tú (todas tus tocadas)</td>
                @foreach ($temporada['mio']['indice'] as $k => $ind)
                    <td class="text-center {{ $colorIndice($ind) }}" title="{{ $temporada['mio']['conteo'][$k] }} tocadas">{{ number_format($ind, 1, ',', '.') }}</td>
                @endforeach
            </tr>
            </tbody>
        </table>
    </div>
    <p class="mt-2 text-xs text-slate-400">En verde, temporada alta (≥ 1,25); en rojo, temporada baja (≤ 0,75).</p>
    <div class="conclusion">{!! $temporada['conclusion'] !!}</div>
</section>

{{-- 10 · Tasa de aceptación --}}
@php
    $partes = ['realizadas' => ['Realizadas', '#16a34a'], 'en_curso' => ['En curso', '#0ea5e9'], 'rechazadas' => ['Rechazadas', '#dc2626'], 'canceladas' => ['Canceladas', '#94a3b8'], 'por_responder' => ['Por responder', '#f59e0b']];
    $cfgTasa = [
        'type' => 'bar',
        'data' => [
            'labels' => ['Tú', 'Tu género'],
            'datasets' => collect($partes)->map(fn ($p, $k) => ['label' => $p[0], 'data' => [round($tasa['yo'][$k], 1), round($tasa['genero'][$k], 1)], 'backgroundColor' => $p[1]])->values()->all(),
        ],
        'options' => ['indexAxis' => 'y', 'scales' => ['x' => ['stacked' => true, 'max' => 100], 'y' => ['stacked' => true]]],
    ];
@endphp
<section id="aceptacion" class="card mt-6 scroll-mt-6">
    <h2 class="text-xl font-bold">10 · Tasa de aceptación</h2>
    <p class="subtitulo">Cómo terminan las solicitudes con fecha en el período y cuánto se tarda en responderlas, frente a los músicos de tu género en {{ $musico->ciudad->nombre }}.</p>

    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([['Solicitudes recibidas', $tasa['yo']['n'], $tasa['genero']['n'].' en tu género', 'entero'],
                   ['Concretadas', $tasa['yo']['realizadas'], pct($tasa['genero']['realizadas'], 0).' en tu género', 'pct'],
                   ['Rechazadas por ti', $tasa['yo']['rechazadas'], pct($tasa['genero']['rechazadas'], 0).' en tu género', 'pct'],
                   ['Tiempo de respuesta', $tasa['yo']['horas_respuesta'], number_format($tasa['genero']['horas_respuesta'] ?? 0, 1, ',', '.').' h en tu género', 'horas']] as [$titulo, $valor, $comparacion, $fmt])
            <div class="rounded-xl border border-slate-200 p-5">
                <p class="text-sm text-slate-500">{{ $titulo }}</p>
                <p class="mt-1 text-3xl font-bold">
                    {{ $valor === null ? '—' : match ($fmt) { 'pct' => pct($valor, 0), 'horas' => number_format($valor, 1, ',', '.').' h', default => $valor } }}
                </p>
                <p class="mt-1 text-sm text-slate-500">{{ $comparacion }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <p class="text-slate-500">Cómo terminan las solicitudes (%)</p>
            <div class="mt-3 h-48"><canvas data-chart="{{ json_encode($cfgTasa) }}"></canvas></div>
        </div>
        <div class="space-y-3 text-sm">
            <p class="text-slate-500">¿Responder rápido importa?</p>
            <div class="rounded-xl bg-green-50 p-4"><p class="text-xs text-green-700">Respondidas en menos de 24 h</p><p class="text-2xl font-bold text-green-700">{{ $tasa['cancela_rapida'] !== null ? pct($tasa['cancela_rapida'], 0) : '—' }}</p><p class="text-xs text-slate-500">se cancelan después</p></div>
            <div class="rounded-xl bg-red-50 p-4"><p class="text-xs text-red-700">Respondidas en 24 h o más</p><p class="text-2xl font-bold text-red-700">{{ $tasa['cancela_lenta'] !== null ? pct($tasa['cancela_lenta'], 0) : '—' }}</p><p class="text-xs text-slate-500">se cancelan después</p></div>
            <p class="text-xs text-slate-400">Tú respondes el {{ $tasa['yo']['en_24h'] !== null ? pct($tasa['yo']['en_24h'], 0) : '—' }} de tus solicitudes en menos de 24 h (tu género, {{ $tasa['genero']['en_24h'] !== null ? pct($tasa['genero']['en_24h'], 0) : '—' }}).</p>
        </div>
    </div>
    <div class="conclusion">{!! $tasa['conclusion'] !!}</div>
</section>

{{-- 11 · Clientes que repiten --}}
@php
    $cfgClientes = [
        'type' => 'bar',
        'data' => ['labels' => array_keys($clientes['distribucion']), 'datasets' => [[
            'label' => 'Clientes', 'data' => array_values($clientes['distribucion']), 'backgroundColor' => ['#cbd5e1', '#a5b4fc', '#818cf8', '#5b4fd8'],
        ]]],
        'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]],
    ];
    $f1 = fn ($v, $d = 1) => $v === null ? '—' : number_format($v, $d, ',', '.');
@endphp
<section id="clientes" class="card mt-6 scroll-mt-6">
    <h2 class="text-xl font-bold">11 · Clientes que repiten</h2>
    <p class="subtitulo">Cuántos clientes te vuelven a contratar y cuánto valen, frente a los músicos de tu género en {{ $musico->ciudad->nombre }}.</p>

    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 p-5"><p class="text-sm text-slate-500">Te volvieron a contratar</p><p class="mt-1 text-3xl font-bold">{{ $clientes['yo']['tasa'] !== null ? pct($clientes['yo']['tasa'], 0) : '—' }}</p><p class="mt-1 text-sm text-slate-500">{{ $clientes['genero']['tasa'] !== null ? pct($clientes['genero']['tasa'], 0) : '—' }} en tu género</p></div>
        <div class="rounded-xl border border-slate-200 p-5"><p class="text-sm text-slate-500">Contrataciones por cliente</p><p class="mt-1 text-3xl font-bold">{{ $f1($clientes['yo']['por_cliente']) }}</p><p class="mt-1 text-sm text-slate-500">{{ $f1($clientes['genero']['por_cliente']) }} en tu género</p></div>
        <div class="rounded-xl border border-slate-200 p-5"><p class="text-sm text-slate-500">Ingreso por cliente</p><p class="mt-1 text-3xl font-bold">{{ $clientes['yo']['ingreso_cliente'] !== null ? dinero($clientes['yo']['ingreso_cliente'], 0) : '—' }}</p><p class="mt-1 text-sm text-slate-500">{{ $clientes['yo']['clientes'] }} clientes distintos</p></div>
        <div class="rounded-xl border border-slate-200 p-5"><p class="text-sm text-slate-500">Ingresos de clientes fieles</p><p class="mt-1 text-3xl font-bold">{{ $clientes['yo']['ingreso_fieles'] !== null ? pct($clientes['yo']['ingreso_fieles'], 0) : '—' }}</p><p class="mt-1 text-sm text-slate-500">top 3 = {{ $clientes['yo']['concentracion'] !== null ? pct($clientes['yo']['concentracion'], 0) : '—' }} de tus ingresos</p></div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <div>
            <p class="text-slate-500">Clientes según cuántas veces te contrataron</p>
            <div class="mt-3 h-60"><canvas data-chart="{{ json_encode($cfgClientes) }}"></canvas></div>
        </div>
        <div>
            <p class="text-slate-500">Tus mejores clientes</p>
            <table class="tabla mt-2">
                <thead><tr><th>Cliente</th><th class="text-right">Veces</th><th class="text-right">Tu ingreso</th><th class="text-right">Última vez</th></tr></thead>
                <tbody>
                @foreach ($clientes['top'] as $cl)
                    <tr><td class="font-medium">{{ $cl['nombre'] }}</td><td class="text-right">{{ $cl['veces'] }}</td><td class="text-right">{{ dinero($cl['ingreso'], 0) }}</td><td class="text-right">{{ \Illuminate\Support\Carbon::parse($cl['ultima'])->format('d/m/Y') }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <div class="conclusion">{!! $clientes['conclusion'] !!}</div>
</section>

{{-- 12 · Reputación --}}
@php
    $cfgEstrellas = [
        'type' => 'bar',
        'data' => ['labels' => $reputacion['distribucion']->keys()->map(fn ($e) => $e.' ★')->all(), 'datasets' => [[
            'label' => 'Reseñas', 'data' => $reputacion['distribucion']->values()->all(), 'backgroundColor' => ['#16a34a', '#84cc16', '#f59e0b', '#f97316', '#dc2626'],
        ]]],
        'options' => ['indexAxis' => 'y', 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]],
    ];
    $estrellas = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', '.').' ★';
@endphp
<section id="reputacion" class="card mt-6 scroll-mt-6">
    <h2 class="text-xl font-bold">12 · Reputación</h2>
    <p class="subtitulo">Cómo te califican según el servicio, el tipo de evento y el local, y si el tamaño del público influye en tus reseñas.</p>

    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 p-5"><p class="text-sm text-slate-500">Tu calificación</p><p class="mt-1 text-3xl font-bold">{{ $reputacion['yo']['promedio'] !== null ? number_format($reputacion['yo']['promedio'], 2, ',', '.').' ★' : '—' }}</p><p class="mt-1 text-sm text-slate-500">{{ $reputacion['yo']['n'] }} reseñas · tu género {{ $reputacion['promedio_genero'] !== null ? number_format($reputacion['promedio_genero'], 2, ',', '.').' ★' : '—' }}</p></div>
        <div class="rounded-xl border border-slate-200 p-5"><p class="text-sm text-slate-500">Reseñas de 5 ★</p><p class="mt-1 text-3xl font-bold">{{ $reputacion['yo']['cinco'] !== null ? pct($reputacion['yo']['cinco'], 0) : '—' }}</p></div>
        <div class="rounded-xl border border-slate-200 p-5"><p class="text-sm text-slate-500">Ocupación en tocadas de 5 ★</p><p class="mt-1 text-3xl font-bold text-green-700">{{ $reputacion['yo']['ocupacion_cinco'] !== null ? pct($reputacion['yo']['ocupacion_cinco'], 0) : '—' }}</p></div>
        <div class="rounded-xl border border-slate-200 p-5"><p class="text-sm text-slate-500">Ocupación en tocadas de menos ★</p><p class="mt-1 text-3xl font-bold text-amber-700">{{ $reputacion['yo']['ocupacion_menos'] !== null ? pct($reputacion['yo']['ocupacion_menos'], 0) : '—' }}</p></div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div>
            <p class="text-slate-500">Distribución de estrellas</p>
            <div class="mt-3 h-56"><canvas data-chart="{{ json_encode($cfgEstrellas) }}"></canvas></div>
        </div>
        @foreach ([['Por tipo de evento', $reputacion['por_evento']], ['Por servicio · por local', $reputacion['por_servicio']->concat($reputacion['por_local'])]] as [$titulo, $lista])
            <div>
                <p class="text-slate-500">{{ $titulo }}</p>
                <table class="tabla mt-2">
                    <tbody>
                    @foreach ($lista as $x)
                        <tr>
                            <td>{{ $x['nombre'] }}</td>
                            <td class="w-32"><div class="h-2 rounded-full bg-slate-100"><div class="h-2 rounded-full {{ $x['promedio'] >= 4.5 ? 'bg-green-500' : ($x['promedio'] >= 4 ? 'bg-lime-500' : 'bg-amber-500') }}" style="width: {{ $x['promedio'] / 5 * 100 }}%"></div></div></td>
                            <td class="text-right font-medium whitespace-nowrap">{{ $estrellas($x['promedio']) }} <span class="text-xs font-normal text-slate-400">({{ $x['n'] }})</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    </div>
    <div class="conclusion">{!! $reputacion['conclusion'] !!}</div>
</section>

{{-- 13 · Proyección de ingresos --}}
@php
    $cfgProyeccion = [
        'type' => 'bar',
        'data' => [
            'labels' => $proyeccion['meses']->map(fn ($m) => mes_corto($m['mes']))->all(),
            'datasets' => [
                ['label' => 'Confirmado', 'data' => $proyeccion['meses']->map(fn ($m) => round($m['confirmado'], 2))->all(), 'backgroundColor' => '#16a34a', 'stack' => 'a'],
                ['label' => 'Solicitudes por responder', 'data' => $proyeccion['meses']->map(fn ($m) => round($m['pendiente'], 2))->all(), 'backgroundColor' => '#fbbf24', 'stack' => 'a'],
                ['label' => 'Por llenar', 'data' => $proyeccion['meses']->map(fn ($m) => round(max(0, $m['por_llenar'] - $m['pendiente']), 2))->all(), 'backgroundColor' => '#e2e8f0', 'stack' => 'a'],
            ],
        ],
        'options' => ['scales' => ['x' => ['stacked' => true], 'y' => ['stacked' => true, 'beginAtZero' => true]]],
    ];
@endphp
<section id="proyeccion" class="card mt-6 scroll-mt-6">
    <h2 class="text-xl font-bold">13 · Proyección de ingresos</h2>
    <p class="subtitulo">Próximos 3 meses desde hoy: lo que ya tienes confirmado frente a lo que sueles ganar en esos meses (tu promedio mensual de {{ dinero($proyeccion['promedio_mensual'], 0) }} × el índice del mismo mes del año pasado).</p>

    <div class="mt-4 grid gap-6 lg:grid-cols-5">
        <div class="lg:col-span-3">
            <div class="h-64"><canvas data-chart="{{ json_encode($cfgProyeccion) }}" data-money="y"></canvas></div>
        </div>
        <div class="lg:col-span-2">
            <table class="tabla">
                <thead><tr><th>Mes</th><th class="text-right">Confirmado</th><th class="text-right">Estimado</th><th class="text-right">Te falta</th></tr></thead>
                <tbody>
                @foreach ($proyeccion['meses'] as $pm)
                    <tr>
                        <td class="font-medium">{{ mes_corto($pm['mes']) }}
                            <div class="mt-1 h-1.5 w-full rounded-full bg-slate-100"><div class="h-1.5 rounded-full bg-green-500" style="width: {{ $pm['avance'] ?? 0 }}%"></div></div>
                        </td>
                        <td class="text-right">{{ dinero($pm['confirmado'], 0) }}</td>
                        <td class="text-right">{{ dinero($pm['estimado'], 0) }}</td>
                        <td class="text-right font-semibold">{{ dinero($pm['por_llenar'], 0) }} <span class="block text-xs font-normal text-slate-400">{{ $pm['tocadas_faltan'] !== null ? '≈ '.$pm['tocadas_faltan'].' tocadas' : '' }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <div class="conclusion">{!! $proyeccion['conclusion'] !!}</div>
</section>

{{-- 14 · Demanda no atendida y precio dinámico --}}
@php
    $dn = $demanda;
    $cfgSaturacion = [
        'type' => 'bar',
        'data' => [
            'labels' => $dn['dias']->pluck('dia')->all(),
            'datasets' => [
                ['label' => 'Realizadas', 'data' => $dn['dias']->pluck('realizadas')->all(), 'backgroundColor' => '#5b4fd8', 'stack' => 'a', 'yAxisID' => 'y'],
                ['label' => 'Pedidos perdidos', 'data' => $dn['dias']->pluck('perdidas')->all(), 'backgroundColor' => '#f87171', 'stack' => 'a', 'yAxisID' => 'y'],
                ['label' => 'Saturación (%)', 'data' => $dn['dias']->map(fn ($d) => round($d['saturacion'], 1))->all(), 'type' => 'line', 'borderColor' => '#f59e0b', 'backgroundColor' => '#f59e0b', 'tension' => 0.3, 'yAxisID' => 'y1'],
            ],
        ],
        'options' => ['scales' => [
            'x' => ['stacked' => true],
            'y' => ['stacked' => true, 'beginAtZero' => true, 'ticks' => ['precision' => 0]],
            'y1' => ['beginAtZero' => true, 'max' => 100, 'position' => 'right', 'grid' => ['drawOnChartArea' => false]],
        ]],
    ];
    $cfgPerdidasMes = [
        'type' => 'bar',
        'data' => ['labels' => array_map('mes_corto', $dn['meses']), 'datasets' => [
            ['label' => 'Realizadas', 'data' => $dn['por_mes']['realizadas'], 'backgroundColor' => '#c7d2fe'],
            ['label' => 'Pedidos perdidos', 'data' => $dn['por_mes']['perdidas'], 'backgroundColor' => '#f87171'],
        ]],
        'options' => ['scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]],
    ];
    $colorMult = fn ($m) => $m > 1 ? 'bg-green-100 text-green-800' : ($m < 1 ? 'bg-sky-100 text-sky-800' : 'bg-slate-100 text-slate-600');
@endphp
<section id="demanda" class="card mt-6 scroll-mt-6">
    <h2 class="text-xl font-bold">14 · Demanda no atendida y precio dinámico</h2>
    <p class="subtitulo">Clientes que quisieron contratarte en fechas en las que ya estabas ocupado (registrado cuando intentan solicitar o dejan su interés). Con esa demanda se calcula qué tan saturado está cada día y cuánto podrías cobrar.</p>

    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 p-5"><p class="text-sm text-slate-500">Pedidos que no pudiste atender</p><p class="mt-1 text-3xl font-bold">{{ $dn['resumen']['n'] }}</p><p class="mt-1 text-sm text-slate-500">{{ $dn['resumen']['por_contratacion'] }} por otra tocada · {{ $dn['resumen']['por_bloqueo'] }} por bloqueo</p></div>
        <div class="rounded-xl border border-red-200 bg-red-50 p-5"><p class="text-sm text-red-700">Ingreso que dejaste de ganar</p><p class="mt-1 text-3xl font-bold text-red-700">{{ dinero($dn['resumen']['perdido'], 0) }}</p><p class="mt-1 text-sm text-red-700">{{ $dn['resumen']['relativo'] !== null ? pct($dn['resumen']['relativo'], 0).' de lo que ganaste' : '' }}</p></div>
        <div class="rounded-xl border border-slate-200 p-5"><p class="text-sm text-slate-500">Día más saturado</p><p class="mt-1 text-3xl font-bold">{{ $dn['dia_alto']['dia'] }}</p><p class="mt-1 text-sm text-slate-500">{{ pct($dn['dia_alto']['saturacion'], 0) }} de pedidos sin atender</p></div>
        <div class="rounded-xl border border-slate-200 p-5"><p class="text-sm text-slate-500">Costo de oportunidad</p><p class="mt-1 text-3xl font-bold">{{ $dn['resumen']['mejores'] }}</p><p class="mt-1 text-sm text-slate-500">pedidos mejor pagados que lo que tenías (+{{ dinero($dn['resumen']['diferencia_mejores'], 0) }})</p></div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <div>
            <p class="text-slate-500">Saturación por día de la semana</p>
            <div class="mt-3 h-64"><canvas data-chart="{{ json_encode($cfgSaturacion) }}"></canvas></div>
        </div>
        <div>
            <p class="text-slate-500">Realizadas vs. pedidos perdidos por mes</p>
            <div class="mt-3 h-64"><canvas data-chart="{{ json_encode($cfgPerdidasMes) }}"></canvas></div>
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-5">
        <div class="lg:col-span-3">
            <p class="font-semibold">Precio dinámico sugerido</p>
            <table class="tabla mt-2">
                <thead>
                    <tr><th>Día</th><th class="text-right">Realizadas</th><th class="text-right">Perdidos</th><th class="text-right">Saturación</th><th class="text-right">Ajuste</th></tr>
                </thead>
                <tbody>
                @foreach ($dn['dias'] as $d)
                    <tr>
                        <td class="font-medium">{{ $d['dia'] }}</td>
                        <td class="text-right">{{ $d['realizadas'] }}</td>
                        <td class="text-right">{{ $d['perdidas'] }}</td>
                        <td class="text-right">{{ pct($d['saturacion'], 0) }}</td>
                        <td class="text-right"><span class="badge {{ $colorMult($d['multiplicador']) }}">{{ $d['multiplicador'] > 1 ? '+' : '' }}{{ pct(($d['multiplicador'] - 1) * 100, 0) }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <table class="tabla mt-4">
                <thead><tr><th>Servicio</th><th class="text-right">Precio actual</th><th class="text-right">{{ $dn['dia_alto']['dia'] }}</th><th class="text-right">{{ $dn['dia_bajo']['dia'] }}</th></tr></thead>
                <tbody>
                @foreach ($dn['precios'] as $p)
                    <tr>
                        <td class="font-medium">{{ $p['servicio'] }} <span class="text-xs text-slate-400">· {{ $p['forma'] }}</span></td>
                        <td class="text-right">{{ dinero($p['base'], 0) }}</td>
                        <td class="text-right font-semibold text-green-700">{{ dinero($p['alto'], 0) }}</td>
                        <td class="text-right {{ $p['bajo'] < $p['base'] ? 'text-sky-700' : '' }}">{{ dinero($p['bajo'], 0) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="mt-2 text-xs text-slate-400">Ajuste = 1 + saturación × 0,6 (máx. +30 %) si hay al menos 10 pedidos ese día; −10 % (promoción) en días con menos de la mitad de tus tocadas promedio.</p>
        </div>
        <div class="lg:col-span-2 space-y-4">
            <div>
                <p class="font-semibold">Próximas fechas calientes libres</p>
                <p class="text-xs text-slate-500">Días de alta demanda que aún tienes libres por la noche · {{ $dn['principal'] }}</p>
                <ul class="mt-2 space-y-1 text-sm">
                    @forelse ($dn['calientes'] as $cal)
                        <li class="flex items-center justify-between rounded-lg bg-green-50 px-3 py-2">
                            <span>{{ ucfirst($cal['fecha']->translatedFormat('l d/m')) }}</span>
                            <span class="font-semibold text-green-700">{{ $cal['precio'] !== null ? dinero($cal['precio'], 0) : '' }} <span class="text-xs font-normal">(+{{ pct(($cal['multiplicador'] - 1) * 100, 0) }})</span></span>
                        </li>
                    @empty
                        <li class="text-slate-500">No hay fechas calientes libres en los próximos 60 días.</li>
                    @endforelse
                </ul>
            </div>
            <div>
                <p class="font-semibold">Últimos pedidos perdidos</p>
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach ($dn['ultimas'] as $u)
                        <li class="rounded-lg bg-slate-50 px-3 py-2">
                            {{ $u->fecha_evento->format('d/m/Y') }} {{ substr($u->hora_inicio, 0, 5) }} · {{ $u->servicio_nombre }} · <b>{{ dinero($u->mi_parte, 0) }}</b>
                            <span class="block text-xs text-slate-500">{{ $u->motivo === 'bloqueo' ? 'Tenías el día bloqueado' : 'Estabas tocando'.($u->ocupante_parte !== null ? ' (te dejó '.dinero($u->ocupante_parte, 0).')' : '') }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
    <div class="conclusion">{!! $dn['conclusion'] !!}</div>
</section>

{{-- 15 · ¿Qué formación rinde más? --}}
@php
    $fo = $formaciones;
    $pred = $fo['modelo']['prediccion'] ?? collect();
    $cfgFormaciones = [
        'type' => 'bar',
        'data' => [
            'labels' => $fo['por_formacion']->pluck('nombre')->all(),
            'datasets' => [
                ['label' => 'Precio por hora del conjunto', 'data' => $fo['por_formacion']->map(fn ($x) => round($x['precio_hora'], 2))->all(), 'backgroundColor' => '#c7d2fe'],
                ['label' => 'Ingreso por integrante por hora', 'data' => $fo['por_formacion']->map(fn ($x) => round($x['por_integrante_hora'], 2))->all(), 'backgroundColor' => '#5b4fd8'],
                ['label' => 'Por integrante según el modelo', 'type' => 'line', 'data' => $fo['por_formacion']->map(fn ($x) => isset($pred[$x['formacion']]) ? round($pred[$x['formacion']]['por_integrante_hora'], 2) : null)->all(),
                    'borderColor' => '#f59e0b', 'backgroundColor' => '#f59e0b', 'borderDash' => [5, 4], 'tension' => 0.3],
            ],
        ],
        'options' => ['scales' => ['y' => ['beginAtZero' => true]]],
    ];
@endphp
<section id="formaciones" class="card mt-6 scroll-mt-6">
    <h2 class="text-xl font-bold">15 · ¿Qué formación rinde más?</h2>
    <p class="subtitulo">Solista, dúo, trío o cuarteto: cuánto cobra el conjunto y cuánto le queda a cada integrante por hora, en {{ $musico->ciudad->nombre }} ({{ $fo['total'] }} contrataciones realizadas, todos los géneros).</p>

    <div class="mt-4 grid gap-6 lg:grid-cols-5">
        <div class="lg:col-span-3">
            <div class="h-72"><canvas data-chart="{{ json_encode($cfgFormaciones) }}" data-money="y"></canvas></div>
        </div>
        <div class="lg:col-span-2">
            <table class="tabla">
                <thead><tr><th>Formación</th><th class="text-right">Contrat.</th><th class="text-right">Por integrante/h</th><th class="text-right">Público</th><th class="text-right">★</th></tr></thead>
                <tbody>
                @php $mejorF = $fo['por_formacion']->sortByDesc('por_integrante_hora')->first(); @endphp
                @foreach ($fo['por_formacion'] as $x)
                    <tr @class(['bg-green-50' => $mejorF && $x['formacion'] === $mejorF['formacion']])>
                        <td class="font-medium">{{ $x['nombre'] }} <span class="block text-xs text-slate-400">sobre todo {{ mb_strtolower($x['evento_top']) }}</span></td>
                        <td class="text-right">{{ $x['n'] }}</td>
                        <td class="text-right font-semibold">{{ dinero($x['por_integrante_hora'], 0) }}</td>
                        <td class="text-right">{{ $x['ocupacion'] !== null ? pct($x['ocupacion'], 0) : '—' }}</td>
                        <td class="text-right">{{ $x['calificacion'] !== null ? number_format($x['calificacion'], 1, ',', '.') : '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @if ($fo['modelo'])
                <div class="mt-4 rounded-lg bg-amber-50 p-3 text-xs text-amber-900">
                    <b>Modelo de economía de escala</b> (regresión log-lineal, ln(precio/h) = a + b·integrantes):
                    cada integrante extra multiplica el precio del conjunto por {{ number_format(exp($fo['modelo']['b']), 2, ',', '.') }} (+{{ pct($fo['modelo']['aumento_por_integrante'], 0) }}).
                    R² = {{ number_format($fo['modelo']['r2'], 2, ',', '.') }}: el tamaño del grupo explica el {{ pct($fo['modelo']['r2'] * 100, 0) }} de la variación del precio; el resto depende del servicio, el evento y el músico.
                </div>
            @endif
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <div class="overflow-x-auto">
            <p class="font-semibold">Ingreso por integrante por hora, según evento y formación</p>
            <table class="tabla mt-2">
                <thead><tr><th>Evento</th>@foreach (\App\Services\ReporteMusicoService::FORMACIONES as $k => $nom)@if ($fo['por_formacion']->firstWhere('formacion', $k))<th class="text-right">{{ $nom }}</th>@endif @endforeach</tr></thead>
                <tbody>
                @foreach ($fo['matriz'] as $ev => $celdas)
                    <tr>
                        <td class="font-medium">{{ $ev }}</td>
                        @foreach ($celdas as $k => $cel)
                            @continue(! $fo['por_formacion']->firstWhere('formacion', $k))
                            @php $esMejor = ($fo['mejor_por_evento'][$ev]['formacion'] ?? null) === $k; @endphp
                            <td class="text-right {{ $esMejor ? 'bg-green-100 font-bold text-green-800' : (! $cel['confiable'] && $cel['n'] > 0 ? 'text-slate-400' : '') }}" title="{{ $cel['n'] }} contrataciones">
                                {{ $cel['por_integrante_hora'] !== null ? dinero($cel['por_integrante_hora'], 0) : '—' }}
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="mt-2 text-xs text-slate-400">En verde, la formación que más le deja a cada integrante en ese evento (con al menos 3 contrataciones). En gris, casillas con pocos datos.</p>
        </div>
        <div>
            <p class="font-semibold">Tus formaciones frente al mercado</p>
            <table class="tabla mt-2">
                <thead><tr><th>Cómo tocas</th><th class="text-right">Tocadas</th><th class="text-right">Tu parte/h</th><th class="text-right">Mercado/h</th><th class="text-right">Diferencia</th></tr></thead>
                <tbody>
                @foreach ($fo['mias'] as $x)
                    <tr>
                        <td class="font-medium">{{ $x['nombre'] }} <span class="block text-xs text-slate-400">{{ $x['formacion'] }} · sobre todo {{ mb_strtolower($x['evento_top']) }}</span></td>
                        <td class="text-right">{{ $x['n'] }}</td>
                        <td class="text-right font-semibold">{{ dinero($x['tu_hora'], 0) }}</td>
                        <td class="text-right">{{ $x['mercado_hora'] !== null ? dinero($x['mercado_hora'], 0) : '—' }}</td>
                        <td class="text-right {{ ($x['diferencia'] ?? 0) >= 0 ? 'text-green-600' : 'text-red-600' }}">{{ $x['diferencia'] !== null ? (($x['diferencia'] > 0 ? '+' : '').pct($x['diferencia'], 0)) : '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="mt-2 text-xs text-slate-400">Tu parte/h = lo que realmente recibiste (tu reparto) ÷ horas tocadas. Mercado/h = promedio por integrante de las formaciones del mismo tamaño en tu ciudad.</p>
        </div>
    </div>
    <div class="conclusion">{!! $fo['conclusion'] !!}</div>
</section>
{{-- 16 · Ingresos por día de la semana --}}
@php
    $cfgDias = [
        'type' => 'bar',
        'data' => [
            'labels' => $dias['dias']->pluck('dia')->all(),
            'datasets' => [
                ['label' => 'Tú (% de tus ingresos)', 'data' => $dias['dias']->map(fn ($d) => round($d['participacion'], 1))->all(),
                    'backgroundColor' => $dias['dias']->map(fn ($d) => $d['fin_de_semana'] ? '#5b4fd8' : '#a5a0ec')->all()],
                ['label' => 'Tu género en tu ciudad (%)', 'data' => $dias['dias']->map(fn ($d) => round($d['mercado'], 1))->all(),
                    'backgroundColor' => '#cbd5e1'],
            ],
        ],
        'options' => ['scales' => ['y' => ['beginAtZero' => true]]],
    ];
@endphp
<section id="dias" class="card mt-6 scroll-mt-6">
    <h2 class="text-xl font-bold">16 · Ingresos por día de la semana</h2>
    <p class="subtitulo">Qué días te dejan más dinero y cómo se reparte tu trabajo en la semana frente a los músicos de {{ $musico->generoPrincipal->nombre }} en {{ $musico->ciudad->nombre }}. Part. = ingreso del día ÷ ingreso total × 100.</p>

    @if ($dias['total'] > 0)
        <div class="mt-4 h-72"><canvas data-chart="{{ json_encode($cfgDias) }}"></canvas></div>
    @endif

    <div class="mt-4 overflow-x-auto">
        <table class="tabla">
            <thead><tr><th>Día</th><th class="text-right">Contrataciones</th><th class="text-right">Ingresos</th><th class="text-right">Promedio</th><th class="text-right">Por hora</th><th class="text-right">Part.</th><th class="text-right">Part. mercado</th></tr></thead>
            <tbody>
            @foreach ($dias['dias'] as $d)
                <tr @class(['bg-indigo-50/50' => $d['fin_de_semana']])>
                    <td class="font-medium">{{ $d['dia'] }}</td>
                    <td class="text-right">{{ $d['cantidad'] }}</td>
                    <td class="text-right">{{ dinero($d['ingreso']) }}</td>
                    <td class="text-right">{{ $d['cantidad'] ? dinero($d['promedio']) : '—' }}</td>
                    <td class="text-right">{{ $d['cantidad'] ? dinero($d['por_hora']) : '—' }}</td>
                    <td class="text-right">{{ pct($d['participacion'], 0) }}</td>
                    <td class="text-right text-slate-500">{{ pct($d['mercado'], 0) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <p class="mt-2 text-xs text-slate-400">Sombreado: fin de semana (viernes a domingo).</p>
    <div class="conclusion">{!! $dias['conclusion'] !!}</div>
</section>

@endsection
