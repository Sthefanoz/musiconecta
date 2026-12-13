@extends('layouts.app')
@section('title', 'Contrataciones')

@section('content')
@php
    $provSel = (int) ($filtros['provincia_id'] ?? 0);
    $ciudSel = (int) ($filtros['ciudad_id'] ?? 0);
    $ciudadesProv = $provSel ? ($provincias->firstWhere('id', $provSel)?->ciudades ?? collect()) : collect();
    $hayFiltros = collect($filtros)->except('orden')->filter()->isNotEmpty();
@endphp

<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="titulo">Contrataciones</h1>
        <p class="subtitulo">Todas las contrataciones de la plataforma. Filtra, ordena y exporta el resultado a Excel o PDF.</p>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('admin.contrataciones.csv', request()->query()) }}" class="btn btn-light">⬇ Excel (CSV)</a>
        <a href="{{ route('admin.contrataciones.pdf', request()->query()) }}" class="btn btn-light">⬇ PDF</a>
    </div>
</div>

{{-- Filtros (GET: quedan en la URL, se pueden compartir y la paginación los conserva) --}}
<form method="GET" class="card mt-6 grid gap-4 md:grid-cols-2 lg:grid-cols-4">
    <div class="lg:col-span-2">
        <label class="label" for="q">Buscar</label>
        <input class="input" id="q" name="q" value="{{ $filtros['q'] ?? '' }}" maxlength="60" placeholder="Cliente, correo, músico, banda o servicio">
        @error('q')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="label" for="estado">Estado</label>
        <select class="input" id="estado" name="estado">
            <option value="">Todos</option>
            @foreach (\App\Enums\EstadoContratacion::cases() as $e)
                <option value="{{ $e->value }}" @selected(($filtros['estado'] ?? '') === $e->value)>{{ $e->label() }}</option>
            @endforeach
        </select>
        @error('estado')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="label" for="orden">Ordenar por</label>
        <select class="input" id="orden" name="orden">
            @foreach (\App\Http\Controllers\Admin\ContratacionController::ORDENES as $valor => $texto)
                <option value="{{ $valor }}" @selected(($filtros['orden'] ?? 'reciente') === $valor)>{{ $texto }}</option>
            @endforeach
        </select>
    </div>

    {{-- Provincia → Ciudad (mismo dropdown dependiente del resto del sistema) --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:col-span-2" data-ubicacion data-url="{{ url('/ubicacion/provincias/__ID__/ciudades') }}">
        <div>
            <label class="label" for="provincia_id">Provincia</label>
            <select class="input" id="provincia_id" name="provincia_id" data-provincia>
                <option value="">Todas</option>
                @foreach ($provincias as $p)
                    <option value="{{ $p->id }}" @selected($provSel === $p->id)>{{ $p->nombre }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label" for="ciudad_id">Ciudad</label>
            <select class="input" id="ciudad_id" name="ciudad_id" data-ciudad @disabled(! $provSel)>
                <option value="">{{ $provSel ? 'Todas' : 'Primero elige la provincia' }}</option>
                @foreach ($ciudadesProv as $c)
                    <option value="{{ $c->id }}" @selected($ciudSel === $c->id)>{{ $c->nombre }}</option>
                @endforeach
            </select>
            @error('ciudad_id')<p class="error">{{ $message }}</p>@enderror
        </div>
    </div>
    <div>
        <label class="label" for="desde">Evento desde</label>
        <input class="input" type="date" id="desde" name="desde" value="{{ $filtros['desde'] ?? '' }}">
        @error('desde')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="label" for="hasta">Evento hasta</label>
        <input class="input" type="date" id="hasta" name="hasta" value="{{ $filtros['hasta'] ?? '' }}">
        @error('hasta')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div class="flex gap-2 lg:col-span-4">
        <button class="btn btn-primary">Filtrar</button>
        @if ($hayFiltros)<a href="{{ route('admin.contrataciones.index') }}" class="btn btn-light">Quitar filtros</a>@endif
    </div>
</form>

{{-- Resumen del conjunto filtrado (todas las páginas) --}}
<div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="card"><p class="text-sm text-slate-500">Contrataciones</p><p class="text-2xl font-bold">{{ number_format($resumen['cantidad'], 0, ',', '.') }}</p></div>
    <div class="card"><p class="text-sm text-slate-500">Monto total</p><p class="text-2xl font-bold">{{ dinero($resumen['monto']) }}</p></div>
    <div class="card"><p class="text-sm text-slate-500">Comisión de la plataforma</p><p class="text-2xl font-bold">{{ dinero($resumen['comision']) }}</p></div>
    <div class="card"><p class="text-sm text-slate-500">Neto para músicos</p><p class="text-2xl font-bold">{{ dinero($resumen['neto']) }}</p></div>
</div>
@if ($resumen['por_estado']->isNotEmpty())
    <div class="mt-3 flex flex-wrap gap-2 text-sm">
        @foreach ($resumen['por_estado'] as $estado => $n)
            <span class="badge bg-slate-100 text-slate-700">{{ $estado }}: {{ $n }}</span>
        @endforeach
    </div>
@endif

<div class="card mt-6 overflow-x-auto">
    <p class="mb-3 text-sm text-slate-500">
        @if ($contrataciones->total())
            Mostrando {{ $contrataciones->firstItem() }}–{{ $contrataciones->lastItem() }} de {{ $contrataciones->total() }}
        @endif
    </p>
    <table class="tabla">
        <thead><tr><th>#</th><th>Fecha</th><th>Cliente</th><th>Músico / banda</th><th>Servicio</th><th>Evento</th><th>Ciudad</th><th>Estado</th><th class="text-right">Monto</th></tr></thead>
        <tbody>
        @forelse ($contrataciones as $c)
            <tr>
                <td class="text-slate-400">{{ $c->id }}</td>
                <td class="whitespace-nowrap">{{ $c->fecha_evento->format('d/m/Y') }} <span class="text-slate-400">{{ $c->hora_inicio }}</span></td>
                <td>{{ $c->cliente->name }}<div class="text-xs text-slate-400">{{ $c->cliente->email }}</div></td>
                <td>{{ $c->servicio->proveedorNombre() }}</td>
                <td>{{ $c->servicio->nombre }}</td>
                <td>{{ $c->tipoEvento->nombre }}@if ($c->local)<div class="text-xs text-slate-400">{{ $c->local->nombre }}</div>@endif</td>
                <td>{{ $c->ciudad->nombre }}</td>
                <td><span class="badge {{ $c->estado->badge() }}">{{ $c->estado->label() }}</span></td>
                <td class="text-right whitespace-nowrap"><a href="{{ route('contrataciones.show', $c) }}" class="hover:text-marca-600">{{ dinero($c->monto_total) }}</a></td>
            </tr>
        @empty
            <tr><td colspan="9" class="py-6 text-center text-slate-500">No hay contrataciones con esos filtros.</td></tr>
        @endforelse
        </tbody>
    </table>
    <div class="mt-4">{{ $contrataciones->links() }}</div>
</div>
@endsection
