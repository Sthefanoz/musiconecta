@extends('layouts.app')
@section('title', $local->exists ? 'Editar local' : 'Nuevo local')

@section('content')
<h1 class="titulo">{{ $local->exists ? 'Editar '.$local->nombre : 'Nuevo local' }}</h1>
<p class="subtitulo">Los datos se validan en el servidor antes de guardarse.</p>

<form method="POST" action="{{ $local->exists ? route('admin.locales.update', $local) : route('admin.locales.store') }}" class="card mt-6 max-w-3xl space-y-4" novalidate>
    @csrf
    @if ($local->exists) @method('PUT') @endif

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="label" for="nombre">Nombre del local</label>
            <input class="input" id="nombre" name="nombre" value="{{ old('nombre', $local->nombre) }}" placeholder="Ej.: Peña Bohemia Quiteña">
            @error('nombre')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="tipo">Tipo</label>
            <select class="input" id="tipo" name="tipo">
                <option value="">Selecciona…</option>
                @foreach (\App\Models\Local::TIPOS as $t)<option value="{{ $t }}" @selected(old('tipo', $local->tipo) === $t)>{{ $t }}</option>@endforeach
            </select>
            @error('tipo')<p class="error">{{ $message }}</p>@enderror
        </div>
    </div>

    @include('partials.ubicacion', ['ciudadId' => $local->ciudad_id])

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="sm:col-span-2">
            <label class="label" for="direccion">Dirección</label>
            <input class="input" id="direccion" name="direccion" value="{{ old('direccion', $local->direccion) }}">
            @error('direccion')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="capacidad">Capacidad (personas)</label>
            <input class="input" id="capacidad" name="capacidad" type="number" min="1" value="{{ old('capacidad', $local->capacidad) }}">
            @error('capacidad')<p class="error">{{ $message }}</p>@enderror
        </div>
    </div>

    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="activo" value="1" class="accent-marca-600" @checked(old('activo', $local->activo ?? true))>
        Activo (aparece al solicitar contrataciones)
    </label>

    <div class="flex gap-2">
        <button class="btn btn-primary">Guardar</button>
        <a href="{{ route('admin.locales.index') }}" class="btn btn-light">Cancelar</a>
    </div>
</form>
@endsection
