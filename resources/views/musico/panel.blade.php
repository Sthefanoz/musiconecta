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
    <a href="#locales" class="tab">Dónde tocar</a>
    <a href="#exito" class="tab">Éxito de tocadas</a>
</nav>

<form method="GET" class="mt-6 flex flex-wrap items-end gap-4">
    <div><label class="label">Desde</label><input class="input" type="date" name="desde" value="{{ $desde->toDateString() }}"></div>
    <div><label class="label">Hasta</label><input class="input" type="date" name="hasta" value="{{ $hasta->toDateString() }}"></div>
    <button class="btn btn-primary">Aplicar</button>
    <a href="{{ route('musico.panel') }}" class="btn btn-light">Últimos 12 meses</a>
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
    <h2 class="text-xl font-bold">6 · Dónde tocar</h2>
    <p class="subtitulo">Qué géneros se han tocado en los locales de {{ $locales['ciudad'] }} ({{ $locales['total'] }} contrataciones en el período) y dónde tiene demanda {{ mb_strtolower($locales['genero']) }}.</p>

    @if ($locales['total'] > 0)
        @if ($locales['perfil']->isNotEmpty())
            <div class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                <span class="text-slate-500">Tu perfil según tus últimas {{ $locales['ultimas'] }} tocadas:</span>
                @foreach ($locales['perfil'] as $g => $p)
                    <span class="badge bg-marca-100 text-marca-700">{{ $g }} {{ pct($p, 0) }}</span>
                @endforeach
            </div>
        @endif

        @if ($locales['recomendados']->isNotEmpty())
            <div class="mt-4 grid gap-4 md:grid-cols-3">
                @foreach ($locales['recomendados'] as $r)
                    <div class="rounded-xl border border-green-200 bg-green-50 p-5">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="text-xs font-semibold tracking-wider text-green-700 uppercase">Recomendado</p>
                                <p class="mt-1 text-lg font-bold">{{ $r['local'] }}</p>
                                <p class="text-sm text-slate-500">{{ $r['tipo'] }} · aforo {{ $r['aforo'] }} personas</p>
                            </div>
                            <div class="text-right">
                                <p class="text-3xl font-bold text-green-700">{{ $r['match'] }}%</p>
                                <p class="text-xs text-green-700">match</p>
                            </div>
                        </div>
                        <div class="mt-3 h-2 w-full rounded-full bg-green-100"><div class="h-2 rounded-full bg-green-600" style="width: {{ $r['match'] }}%"></div></div>
                        <p class="mt-3 text-sm">Coincide un {{ pct($r['afinidad'], 0) }} con lo que tocas · se llena al {{ pct($r['exito'], 0) }} · {{ dinero($r['pago_promedio'], 0) }} por evento · aún no tocas ahí</p>
                        @if ($r['dueno_nombre'])
                            <div class="mt-3 border-t border-green-200 pt-3 text-sm">
                                <p class="font-semibold">{{ $r['dueno_nombre'] }}</p>
                                <p class="text-slate-600">{{ $r['dueno_telefono'] }} · <a class="text-marca-600 hover:underline" href="mailto:{{ $r['dueno_email'] }}">{{ $r['dueno_email'] }}</a></p>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="mt-2 text-xs text-slate-400">Match = 70 % afinidad (géneros de tus últimas tocadas vs. géneros que suenan en el local) + 30 % éxito (ocupación del local con esos géneros: asistentes ÷ aforo).</p>
        @endif

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <div>
                <p class="text-slate-500">Géneros tocados en los locales, por mes</p>
                <div class="mt-3 h-72"><canvas data-chart="{{ json_encode($cfgLocalesMes) }}"></canvas></div>
            </div>
            <div>
                <p class="text-slate-500">Mezcla de géneros en cada local (% de sus contrataciones)</p>
                <div class="mt-3 h-72"><canvas data-chart="{{ json_encode($cfgMezcla) }}"></canvas></div>
            </div>
        </div>

        <table class="tabla mt-6">
            <thead><tr><th class="text-right">Match</th><th>Local</th><th>Tipo</th><th class="text-right">Aforo</th><th>Género que más suena</th><th class="text-right">Contrat.</th><th class="text-right">De tu género</th><th class="text-right">% de tu género</th><th class="text-right">Pago prom.</th><th class="text-right">Tendencia</th><th class="text-right">Tú tocaste</th></tr></thead>
            <tbody>
            @foreach ($locales['locales'] as $l)
                <tr>
                    <td class="text-right"><span class="badge {{ $l['match'] >= 75 ? 'bg-green-100 text-green-700' : ($l['match'] >= 50 ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-600') }}">{{ $l['match'] }}%</span></td>
                    <td class="font-medium">{{ $l['local'] }}</td>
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
                    <td class="text-right">
                        @if ($l['mis_veces'] > 0) {{ $l['mis_veces'] }} {{ $l['mis_veces'] === 1 ? 'vez' : 'veces' }}
                        @else <span class="badge bg-amber-100 text-amber-800">Nunca</span> @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="mt-2 text-xs text-slate-400">Tendencia: contrataciones de tu género en los últimos 3 meses del período frente a los 3 anteriores.</p>
    @endif
    <div class="conclusion">{!! $locales['conclusion'] !!}</div>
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
            <thead><tr><th>Local</th><th class="text-right">Capacidad</th><th class="text-right">Tocadas</th><th class="text-right">Ocupación prom.</th><th class="text-right">Tu género</th><th class="text-right">Tus tocadas</th><th class="text-right">Tu ocupación</th><th>Género que más llena</th></tr></thead>
            <tbody>
            @foreach ($exito['por_local'] as $l)
                <tr>
                    <td class="font-medium">{{ $l['local'] }}</td>
                    <td class="text-right">{{ $l['capacidad'] }}</td>
                    <td class="text-right">{{ $l['n'] }}</td>
                    <td class="text-right">{{ pct($l['ocupacion'], 0) }}</td>
                    <td class="text-right">{{ $l['ocupacion_genero'] !== null ? pct($l['ocupacion_genero'], 0) : '—' }}</td>
                    <td class="text-right">{{ $l['mis_tocadas'] ?: '—' }}</td>
                    <td class="text-right font-medium">
                        @if ($l['mi_ocupacion'] !== null)
                            <span class="{{ $l['mi_ocupacion'] >= $l['ocupacion'] ? 'text-green-600' : 'text-red-600' }}">{{ pct($l['mi_ocupacion'], 0) }}</span>
                            <span class="text-xs font-normal text-slate-400">({{ round($l['mis_asistentes']) }}/{{ $l['capacidad'] }})</span>
                        @else — @endif
                    </td>
                    <td>{{ $l['mejor_genero'] }} <span class="text-slate-400">· {{ pct($l['mejor_ocupacion'], 0) }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="mt-2 text-xs text-slate-400">Tu ocupación en verde si superas el promedio del local, en rojo si estás por debajo.</p>
    @endif
    <div class="conclusion">{!! $exito['conclusion'] !!}</div>
</section>
@endsection
