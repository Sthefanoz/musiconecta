@extends('layouts.app')
@section('title', 'Comparar locales')

@php
    $colores = ['#5b4fd8', '#0ea5e9', '#16a34a', '#f59e0b', '#db2777'];
    $nombreGenero = mb_strtolower($r['genero']->nombre);
    $c = $r['comparados'];
    $etiquetas = array_map('mes_corto', $r['meses']);

    $cfgContrataciones = [
        'type' => 'line',
        'data' => ['labels' => $etiquetas, 'datasets' => array_map(fn ($s) => ['label' => $s['local'], 'data' => $s['valores'], 'tension' => 0.3], $r['contrataciones_mes'])],
        'options' => ['scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]],
    ];
    $cfgOcupacion = [
        'type' => 'line',
        'data' => ['labels' => $etiquetas, 'datasets' => array_map(fn ($s) => ['label' => $s['local'], 'data' => $s['valores'], 'tension' => 0.3, 'spanGaps' => true], $r['ocupacion_mes'])],
        'options' => ['scales' => ['y' => ['beginAtZero' => true, 'max' => 100]]],
    ];
    $cfgPago = [
        'type' => 'bar',
        'data' => [
            'labels' => $c->pluck('nombre')->all(),
            'datasets' => [[
                'label' => 'Pago promedio por evento',
                'data' => $c->map(fn ($l) => round($l['pago'] ?? 0, 2))->all(),
                'backgroundColor' => array_slice($colores, 0, max(1, $c->count())),
            ]],
        ],
        'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['beginAtZero' => true]]],
    ];
    $cfgMezcla = [
        'type' => 'bar',
        'data' => ['labels' => $c->pluck('nombre')->all(), 'datasets' => array_map(fn ($s) => ['label' => $s['genero'], 'data' => $s['valores']], $r['mezcla'])],
        'options' => ['indexAxis' => 'y', 'scales' => ['x' => ['stacked' => true, 'max' => 100], 'y' => ['stacked' => true]]],
    ];

    // Filas de la tabla comparativa: [etiqueta, clave, formato, mayor es mejor]
    $metricas = [
        ['Match contigo', 'match', 'match', true],
        ['Tipo', 'tipo', 'texto', null],
        ['Aforo', 'capacidad', 'entero', null],
        ['Contrataciones', 'n', 'entero', true],
        ['Ocupación promedio', 'ocupacion', 'pct', true],
        ['Asistentes promedio', 'asistentes', 'entero', true],
        ['Tocadas con lleno (≥ 90 %)', 'llenos', 'pct', true],
        ['Pago promedio por evento', 'pago', 'dinero', true],
        ['Género que más suena', 'genero_dominante', 'texto', null],
        ['Géneros distintos', 'generos', 'entero', null],
        ['Contrataciones de '.$nombreGenero, 'genero_n', 'entero', true],
        ['Presencia de '.$nombreGenero, 'mi_genero', 'pct', true],
        ['Ocupación con '.$nombreGenero, 'genero_ocupacion', 'pct', true],
        ['Pago con '.$nombreGenero, 'genero_pago', 'dinero', true],
        ['Veces que tocaste ahí', 'mis_tocadas', 'entero', null],
        ['Dueño', 'dueno_nombre', 'dueno', null],
    ];
    $formato = fn ($v, $f) => $v === null ? '—' : match ($f) {
        'pct' => pct($v, 0), 'match' => $v.'%', 'dinero' => dinero($v, 0), 'entero' => number_format(round($v), 0, ',', '.'), default => $v,
    };
@endphp

@section('content')
<h1 class="titulo">Comparar locales</h1>
<p class="subtitulo">Pon lado a lado los locales de una ciudad: cuánto se toca, qué tan llenos están, cuánto pagan y qué géneros suenan.</p>

<form id="filtros" method="GET" class="card mt-6 space-y-4">
    @include('partials.ubicacion', ['ciudadId' => $r['ciudad']->id])
    <div class="flex flex-wrap items-end gap-4">
        <div>
            <label class="label" for="genero_id">Género a comparar</label>
            <select class="input w-56" name="genero_id" id="genero_id">
                @foreach ($generos as $g)
                    <option value="{{ $g->id }}" @selected($r['genero']->id === $g->id)>{{ $g->nombre }}{{ $g->id === $musico->genero_principal_id ? ' (tu género)' : '' }}</option>
                @endforeach
            </select>
        </div>
        <div><label class="label">Desde</label><input class="input" type="date" name="desde" value="{{ $desde->toDateString() }}"></div>
        <div><label class="label">Hasta</label><input class="input" type="date" name="hasta" value="{{ $hasta->toDateString() }}"></div>
        <button class="btn btn-primary">Comparar</button>
        <a href="{{ route('musico.locales') }}" class="btn btn-light">Restablecer</a>
        <p class="text-xs text-slate-500">Marca hasta {{ \App\Services\ReporteLocalesService::MAX_COMPARAR }} locales en la tabla de abajo. Si no eliges, se comparan los 4 con mayor match contigo (o, si eliges otro género, los 4 donde más se toca).</p>
    </div>
</form>

{{-- Match: perfil del músico según sus últimas tocadas y locales recomendados con el contacto del dueño --}}
@if ($r['perfil']->isNotEmpty())
    <div class="card mt-6">
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <h2 class="mr-2 text-xl font-bold">Tu match con los locales</h2>
            <span class="text-slate-500">Tu perfil según tus últimas {{ $r['ultimas'] }} tocadas:</span>
            @foreach ($r['perfil'] as $g => $p)
                <span class="badge bg-marca-100 text-marca-700">{{ $g }} {{ pct($p, 0) }}</span>
            @endforeach
        </div>

        @if ($r['recomendados']->isNotEmpty())
            <div class="mt-4 grid gap-4 md:grid-cols-3">
                @foreach ($r['recomendados'] as $rec)
                    <div class="rounded-xl border border-green-200 bg-green-50 p-5">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="text-xs font-semibold tracking-wider text-green-700 uppercase">Recomendado</p>
                                <p class="mt-1 text-lg font-bold">{{ $rec['nombre'] }}</p>
                                <p class="text-sm text-slate-500">{{ $rec['tipo'] }} · aforo {{ $rec['capacidad'] }} personas</p>
                            </div>
                            <div class="text-right">
                                <p class="text-3xl font-bold text-green-700">{{ $rec['match'] }}%</p>
                                <p class="text-xs text-green-700">match</p>
                            </div>
                        </div>
                        <div class="mt-3 h-2 w-full rounded-full bg-green-100"><div class="h-2 rounded-full bg-green-600" style="width: {{ $rec['match'] }}%"></div></div>
                        <p class="mt-3 text-sm">Coincide un {{ pct($rec['afinidad'], 0) }} con lo que tocas · se llena al {{ pct($rec['exito'], 0) }} · {{ $rec['pago'] !== null ? dinero($rec['pago'], 0).' por evento · ' : '' }}aún no tocas ahí</p>
                        @if ($rec['dueno_nombre'])
                            <div class="mt-3 border-t border-green-200 pt-3 text-sm">
                                <p class="font-semibold">{{ $rec['dueno_nombre'] }} <span class="font-normal text-slate-500">· dueño</span></p>
                                <p class="text-slate-600">{{ $rec['dueno_telefono'] }} · <a class="text-marca-600 hover:underline" href="mailto:{{ $rec['dueno_email'] }}">{{ $rec['dueno_email'] }}</a></p>
                            </div>
                        @endif
                        <a href="{{ route('musico.propuestas.create', $rec['id']) }}" class="btn btn-primary btn-sm mt-2">Proponer tocar aquí</a>
                    </div>
                @endforeach
            </div>
        @else
            <p class="mt-3 text-sm text-slate-500">No hay locales nuevos en {{ $r['ciudad']->nombre }} con un match de al menos 50 %.</p>
        @endif
        <p class="mt-3 text-xs text-slate-400">Match = 70 % afinidad (géneros de tus últimas tocadas vs. géneros que suenan en el local) + 30 % éxito (ocupación del local con esos géneros: asistentes ÷ aforo).</p>
    </div>
@endif

@if ($c->isEmpty())
    <div class="card mt-6 text-center text-slate-500">No hay locales registrados en {{ $r['ciudad']->nombre }}.</div>
@else
    {{-- Tabla comparativa lado a lado --}}
    <div class="card mt-6 overflow-x-auto">
        <h2 class="text-xl font-bold">Lado a lado · {{ $r['ciudad']->nombre }}</h2>
        <table class="tabla mt-4">
            <thead>
                <tr>
                    <th></th>
                    @foreach ($c as $i => $l)
                        <th class="text-right normal-case"><span class="mr-1 inline-block size-3 rounded-sm align-middle" style="background: {{ $colores[$i % 5] }}"></span><span class="text-sm text-slate-900">{{ $l['nombre'] }}</span></th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
            @foreach ($metricas as [$etiqueta, $clave, $f, $mayorMejor])
                @php
                    $valores = $c->pluck($clave);
                    $mejor = $mayorMejor && $valores->filter(fn ($v) => $v !== null)->count() > 1 ? $valores->filter(fn ($v) => $v !== null)->max() : null;
                @endphp
                <tr>
                    <td class="text-slate-500">{{ $etiqueta }}</td>
                    @foreach ($c as $l)
                        @if ($f === 'dueno')
                            <td class="text-right">
                                @if ($l['dueno_nombre'])
                                    <span class="font-medium">{{ $l['dueno_nombre'] }}</span>
                                    <span class="block text-xs text-slate-500">{{ $l['dueno_telefono'] }}</span>
                                    <a class="block text-xs text-marca-600 hover:underline" href="mailto:{{ $l['dueno_email'] }}">{{ $l['dueno_email'] }}</a>
                                    <a href="{{ route('musico.propuestas.create', $l['id']) }}" class="btn btn-primary btn-sm mt-2">Proponer tocar aquí</a>
                                @else — @endif
                            </td>
                        @else
                            <td class="text-right {{ $mejor !== null && $l[$clave] === $mejor ? 'font-bold text-green-600' : '' }}">{{ $formato($l[$clave], $f) }}</td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="mt-2 text-xs text-slate-400">En verde, el mejor valor de cada fila. Ocupación = asistentes ÷ capacidad.</p>
        <div class="conclusion">{!! $r['conclusion'] !!}</div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <div class="card">
            <h2 class="text-lg font-bold">Contrataciones por mes</h2>
            <div class="mt-3 h-72"><canvas data-chart="{{ json_encode($cfgContrataciones) }}"></canvas></div>
        </div>
        <div class="card">
            <h2 class="text-lg font-bold">Ocupación por mes (%)</h2>
            <div class="mt-3 h-72"><canvas data-chart="{{ json_encode($cfgOcupacion) }}"></canvas></div>
        </div>
        <div class="card">
            <h2 class="text-lg font-bold">Pago promedio por evento</h2>
            <div class="mt-3 h-72"><canvas data-chart="{{ json_encode($cfgPago) }}" data-money="y"></canvas></div>
        </div>
        <div class="card">
            <h2 class="text-lg font-bold">Géneros que suenan en cada local (%)</h2>
            <div class="mt-3 h-72"><canvas data-chart="{{ json_encode($cfgMezcla) }}"></canvas></div>
        </div>
    </div>

    {{-- Mejor día y horario para el género elegido --}}
    @php
        $hz = $r['horarios'];
        $colorCelda = function ($c) {
            if ($c['ocupacion'] === null) {
                return 'background:#f8fafc;color:#94a3b8';
            }
            $a = max(0.08, min(0.9, ($c['ocupacion'] - 45) / 55));

            return 'background:rgba(22,163,74,'.round($a, 2).');color:'.($a > 0.5 ? '#fff' : '#0f172a').($c['confiable'] ? '' : ';opacity:.55');
        };
        $cfgDias = [
            'type' => 'bar',
            'data' => [
                'labels' => $hz['por_dia']->pluck('dia')->all(),
                'datasets' => [
                    ['label' => 'Tocadas', 'data' => $hz['por_dia']->pluck('n')->all(), 'backgroundColor' => '#cbd5e1', 'yAxisID' => 'y'],
                    ['label' => 'Ocupación (%)', 'data' => $hz['por_dia']->map(fn ($d) => $d['ocupacion'] !== null ? round($d['ocupacion'], 1) : null)->all(),
                        'type' => 'line', 'borderColor' => '#16a34a', 'backgroundColor' => '#16a34a', 'tension' => 0.3, 'yAxisID' => 'y1'],
                ],
            ],
            'options' => ['scales' => [
                'y' => ['beginAtZero' => true, 'position' => 'left', 'ticks' => ['precision' => 0]],
                'y1' => ['beginAtZero' => true, 'max' => 100, 'position' => 'right', 'grid' => ['drawOnChartArea' => false]],
            ]],
        ];
    @endphp
    <div class="card mt-6">
        <h2 class="text-xl font-bold">Mejor día y horario · {{ $r['genero']->nombre }}</h2>
        <p class="subtitulo">Ocupación promedio (asistentes ÷ aforo) de las tocadas de {{ $nombreGenero }} en los locales de {{ $r['ciudad']->nombre }}, por día y franja horaria ({{ $hz['total'] }} tocadas).</p>

        <div class="mt-4 grid gap-6 lg:grid-cols-5">
            <div class="overflow-x-auto lg:col-span-3">
                <table class="w-full border-separate border-spacing-1 text-center text-sm">
                    <thead>
                        <tr>
                            <th></th>
                            @foreach (\App\Services\ReporteLocalesService::FRANJAS as $f)
                                <th class="px-2 py-1 text-xs font-semibold text-slate-500">{{ $f }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                    @foreach (\App\Services\ReporteLocalesService::DIAS as $d => $dia)
                        <tr>
                            <td class="pr-2 text-left text-xs font-semibold text-slate-500">{{ $dia }}</td>
                            @foreach (\App\Services\ReporteLocalesService::FRANJAS as $k => $f)
                                @php $cel = $hz['grid'][$d][$k]; @endphp
                                <td class="rounded-lg px-2 py-2" style="{{ $colorCelda($cel) }}" title="{{ $dia }} · {{ $f }}: {{ $cel['n'] }} tocadas{{ $cel['pago'] !== null ? ' · '.dinero($cel['pago'], 0).' por evento' : '' }}">
                                    <span class="block font-bold">{{ $cel['ocupacion'] !== null ? round($cel['ocupacion']).'%' : '—' }}</span>
                                    <span class="block text-[10px] opacity-80">{{ $cel['n'] }} tocadas</span>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <p class="mt-2 text-xs text-slate-400">Más verde = más lleno. Las celdas tenues tienen menos de 3 tocadas con asistencia (poco confiables).</p>
            </div>
            <div class="lg:col-span-2">
                <p class="text-slate-500">Tocadas y ocupación por día</p>
                <div class="mt-3 h-64"><canvas data-chart="{{ json_encode($cfgDias) }}"></canvas></div>
                @if ($hz['mejores']->isNotEmpty())
                    <p class="mt-4 text-sm font-semibold">Mejores momentos</p>
                    <ol class="mt-1 space-y-1 text-sm">
                        @foreach ($hz['mejores'] as $i => $mm)
                            <li><span class="text-slate-400">{{ $i + 1 }}.</span> {{ $mm['dia'] }} · {{ $mm['franja'] }} — <b>{{ pct($mm['ocupacion'], 0) }}</b> <span class="text-slate-400">({{ $mm['n'] }} tocadas, {{ dinero($mm['pago'], 0) }} por evento)</span></li>
                        @endforeach
                    </ol>
                @endif
            </div>
        </div>
        <div class="conclusion">{!! $hz['conclusion'] !!}</div>
    </div>

    {{-- Ranking de todos los locales de la ciudad, con selección para comparar --}}
    <div class="card mt-6 overflow-x-auto">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold">Todos los locales de {{ $r['ciudad']->nombre }}</h2>
            <button form="filtros" class="btn btn-primary btn-sm">Comparar seleccionados</button>
        </div>
        <table class="tabla mt-4">
            <thead><tr><th class="w-10"></th><th class="text-right">Match</th><th>Local</th><th>Tipo</th><th class="text-right">Aforo</th><th class="text-right">Contrat.</th><th class="text-right">Ocupación</th><th class="text-right">Pago prom.</th><th>Género que más suena</th><th class="text-right">% {{ $r['genero']->nombre }}</th><th>Dueño / contacto</th></tr></thead>
            <tbody>
            @foreach ($r['ranking'] as $l)
                <tr @class(['bg-marca-50' => in_array($l['id'], $r['elegidos'])])>
                    <td><input form="filtros" type="checkbox" name="locales[]" value="{{ $l['id'] }}" class="size-4 accent-marca-600" @checked(in_array($l['id'], $r['elegidos']))></td>
                    <td class="text-right">
                        @if ($l['match'] !== null)
                            <span class="badge {{ $l['match'] >= 75 ? 'bg-green-100 text-green-700' : ($l['match'] >= 50 ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-600') }}">{{ $l['match'] }}%</span>
                        @else — @endif
                    </td>
                    <td class="font-medium">{{ $l['nombre'] }}</td>
                    <td>{{ $l['tipo'] }}</td>
                    <td class="text-right">{{ $l['capacidad'] ?? '—' }}</td>
                    <td class="text-right">{{ $l['n'] }}</td>
                    <td class="text-right">{{ $formato($l['ocupacion'], 'pct') }}</td>
                    <td class="text-right">{{ $formato($l['pago'], 'dinero') }}</td>
                    <td>{{ $l['genero_dominante'] ?? '—' }}</td>
                    <td class="text-right">{{ $formato($l['mi_genero'], 'pct') }}</td>
                    <td class="whitespace-nowrap">
                        @if ($l['dueno_nombre'])
                            {{ $l['dueno_nombre'] }}
                            <span class="block text-xs text-slate-500">{{ $l['dueno_telefono'] }} · <a class="text-marca-600 hover:underline" href="mailto:{{ $l['dueno_email'] }}">{{ $l['dueno_email'] }}</a></span>
                            <a href="{{ route('musico.propuestas.create', $l['id']) }}" class="btn btn-primary btn-sm mt-1">Proponer tocar aquí</a>
                        @else <span class="text-slate-400">—</span> @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
