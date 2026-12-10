@extends('layouts.app')
@section('title', 'Datos del local')

@section('content')
<h1 class="titulo">{{ $local->exists ? 'Datos de tu local' : 'Registra tu local' }}</h1>
<p class="subtitulo">Con estos datos los músicos te encuentran en "Dónde tocar" y te envían propuestas. Tu nombre y correo de contacto se toman de tu cuenta.</p>

<form method="POST" action="{{ route('local.perfil.update') }}" class="card mt-6 max-w-3xl space-y-4" novalidate>
    @csrf @method('PUT')
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="label" for="nombre">Nombre del local</label>
            <input class="input" id="nombre" name="nombre" value="{{ old('nombre', $local->nombre) }}" placeholder="Ej.: Peña El Chagra">
            @error('nombre')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="tipo">Tipo</label>
            <select class="input" id="tipo" name="tipo">
                <option value="">Selecciona…</option>
                @foreach (\App\Models\Local::TIPOS as $t)
                    <option value="{{ $t }}" @selected(old('tipo', $local->tipo) === $t)>{{ $t }}</option>
                @endforeach
            </select>
            @error('tipo')<p class="error">{{ $message }}</p>@enderror
        </div>
    </div>

    @include('partials.ubicacion', ['ciudadId' => $local->ciudad_id])

    <div>
        <label class="label" for="direccion">Dirección</label>
        <input class="input" id="direccion" name="direccion" value="{{ old('direccion', $local->direccion) }}">
        @error('direccion')<p class="error">{{ $message }}</p>@enderror
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="label" for="capacidad">Aforo (personas)</label>
            <input class="input" type="number" min="1" id="capacidad" name="capacidad" value="{{ old('capacidad', $local->capacidad) }}">
            @error('capacidad')<p class="error">{{ $message }}</p>@enderror
            <p class="mt-1 text-xs text-slate-500">Con el aforo se mide qué tan lleno estuvo cada evento.</p>
        </div>
        <div>
            <label class="label" for="telefono">Teléfono de contacto</label>
            <input class="input" id="telefono" name="telefono" value="{{ old('telefono', auth()->user()->telefono) }}" placeholder="0991234567">
            @error('telefono')<p class="error">{{ $message }}</p>@enderror
        </div>
    </div>

    <button class="btn btn-primary">{{ $local->exists ? 'Guardar cambios' : 'Registrar local' }}</button>
</form>
@endsection
