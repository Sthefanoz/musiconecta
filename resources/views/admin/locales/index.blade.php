@extends('layouts.app')
@section('title', 'Locales')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="titulo">Locales</h1>
        <p class="subtitulo">Lugares donde se puede tocar. Cada contratación registra el local y así el Core sabe qué géneros se tocan en cada uno.</p>
    </div>
    <a href="{{ route('admin.locales.create') }}" class="btn btn-primary">+ Nuevo local</a>
</div>

<form method="GET" class="mt-6 flex flex-wrap items-end gap-3">
    <input class="input w-64" name="q" value="{{ request('q') }}" placeholder="Nombre del local">
    <select class="input w-56" name="provincia_id">
        <option value="">Todas las provincias</option>
        @foreach ($provincias as $p)<option value="{{ $p->id }}" @selected(request('provincia_id') == $p->id)>{{ $p->nombre }}</option>@endforeach
    </select>
    <button class="btn btn-primary">Filtrar</button>
</form>

<div class="card mt-6 overflow-x-auto">
    <table class="tabla">
        <thead><tr><th>Local</th><th>Tipo</th><th>Ciudad</th><th>Dueño</th><th class="text-right">Aforo</th><th class="text-right">Contrataciones</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        @forelse ($locales as $l)
            <tr @class(['opacity-60' => ! $l->activo])>
                <td class="font-medium">{{ $l->nombre }}</td>
                <td>{{ $l->tipo }}</td>
                <td>{{ $l->ciudad->nombre }} <span class="text-slate-400">· {{ $l->ciudad->provincia->nombre }}</span></td>
                <td>
                    @if ($l->dueno_nombre)
                        {{ $l->dueno_nombre }}
                        <span class="block text-xs text-slate-400">{{ $l->dueno_telefono }} · {{ $l->dueno_email }}</span>
                    @else <span class="text-slate-400">—</span> @endif
                </td>
                <td class="text-right">{{ $l->capacidad ?? '—' }}</td>
                <td class="text-right">{{ $l->contrataciones_count }}</td>
                <td><span class="badge {{ $l->activo ? 'bg-green-100 text-green-700' : 'bg-slate-200 text-slate-600' }}">{{ $l->activo ? 'Activo' : 'Inactivo' }}</span></td>
                <td>
                    <div class="flex justify-end gap-2">
                        <a href="{{ route('admin.locales.edit', $l) }}" class="btn btn-light btn-sm">Editar</a>
                        <form method="POST" action="{{ route('admin.locales.destroy', $l) }}" onsubmit="return confirm('¿Eliminar {{ addslashes($l->nombre) }}?')">@csrf @method('DELETE')
                            <button class="btn btn-sm btn-light text-red-700">Eliminar</button>
                        </form>
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="py-8 text-center text-slate-500">Todavía no hay locales registrados.</td></tr>
        @endforelse
        </tbody>
    </table>
    <div class="mt-4">{{ $locales->links() }}</div>
</div>
@endsection
