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
@endsection
