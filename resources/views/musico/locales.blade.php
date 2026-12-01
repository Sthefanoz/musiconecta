@extends('layouts.app')
@section('title', 'Comparar locales')

@php
    $colores = ['#5b4fd8', '#0ea5e9', '#16a34a', '#f59e0b', '#db2777'];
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
        ['Tipo', 'tipo', 'texto', null],
        ['Capacidad', 'capacidad', 'entero', null],
        ['Contrataciones', 'n', 'entero', true],
        ['Ocupación promedio', 'ocupacion', 'pct', true],
        ['Asistentes promedio', 'asistentes', 'entero', true],
        ['Tocadas con lleno (≥ 90 %)', 'llenos', 'pct', true],
        ['Pago promedio por evento', 'pago', 'dinero', true],
        ['Género que más suena', 'genero_dominante', 'texto', null],
        ['Géneros distintos', 'generos', 'entero', null],
        ['Presencia de '.mb_strtolower($musico->generoPrincipal->nombre), 'mi_genero', 'pct', true],
        ['Veces que tocaste ahí', 'mis_tocadas', 'entero', null],
    ];
    $formato = fn ($v, $f) => $v === null ? '—' : match ($f) {
        'pct' => pct($v, 0), 'dinero' => dinero($v, 0), 'entero' => number_format(round($v), 0, ',', '.'), default => $v,
    };
@endphp

@section('content')
<h1 class="titulo">Comparar locales</h1>
<p class="subtitulo">Pon lado a lado los locales de una ciudad: cuánto se toca, qué tan llenos están, cuánto pagan y qué géneros suenan.</p>

<form id="filtros" method="GET" class="card mt-6 space-y-4">
    @include('partials.ubicacion', ['ciudadId' => $r['ciudad']->id])
    <div class="flex flex-wrap items-end gap-4">
        <div><label class="label">Desde</label><input class="input" type="date" name="desde" value="{{ $desde->toDateString() }}"></div>
        <div><label class="label">Hasta</label><input class="input" type="date" name="hasta" value="{{ $hasta->toDateString() }}"></div>
        <button class="btn btn-primary">Comparar</button>
        <a href="{{ route('musico.locales') }}" class="btn btn-light">Restablecer</a>
        <p class="text-xs text-slate-500">Marca hasta {{ \App\Services\ReporteLocalesService::MAX_COMPARAR }} locales en la tabla de abajo. Si no eliges, se comparan los 4 con más actividad.</p>
    </div>
</form>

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
                        <td class="text-right {{ $mejor !== null && $l[$clave] === $mejor ? 'font-bold text-green-600' : '' }}">{{ $formato($l[$clave], $f) }}</td>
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

    {{-- Ranking de todos los locales de la ciudad, con selección para comparar --}}
    <div class="card mt-6 overflow-x-auto">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold">Todos los locales de {{ $r['ciudad']->nombre }}</h2>
            <button form="filtros" class="btn btn-primary btn-sm">Comparar seleccionados</button>
        </div>
        <table class="tabla mt-4">
            <thead><tr><th class="w-10"></th><th>Local</th><th>Tipo</th><th class="text-right">Capacidad</th><th class="text-right">Contrat.</th><th class="text-right">Ocupación</th><th class="text-right">Pago prom.</th><th>Género que más suena</th><th class="text-right">Tu género</th></tr></thead>
            <tbody>
            @foreach ($r['ranking'] as $l)
                <tr @class(['bg-marca-50' => in_array($l['id'], $r['elegidos'])])>
                    <td><input form="filtros" type="checkbox" name="locales[]" value="{{ $l['id'] }}" class="size-4 accent-marca-600" @checked(in_array($l['id'], $r['elegidos']))></td>
                    <td class="font-medium">{{ $l['nombre'] }}</td>
                    <td>{{ $l['tipo'] }}</td>
                    <td class="text-right">{{ $l['capacidad'] ?? '—' }}</td>
                    <td class="text-right">{{ $l['n'] }}</td>
                    <td class="text-right">{{ $formato($l['ocupacion'], 'pct') }}</td>
                    <td class="text-right">{{ $formato($l['pago'], 'dinero') }}</td>
                    <td>{{ $l['genero_dominante'] ?? '—' }}</td>
                    <td class="text-right">{{ $formato($l['mi_genero'], 'pct') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
