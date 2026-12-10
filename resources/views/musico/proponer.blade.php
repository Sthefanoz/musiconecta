@extends('layouts.app')
@section('title', 'Proponer tocar en '.$local->nombre)

@section('content')
<h1 class="titulo">Proponer tocar en {{ $local->nombre }}</h1>
<p class="subtitulo">{{ $local->tipo }} · {{ $local->direccion }} · {{ $local->ciudad->nombre }} · aforo {{ $local->capacidad }} personas</p>

@if (! $local->user_id)
    <div class="card mt-6 max-w-3xl">
        <p class="font-semibold">Este local todavía no tiene cuenta en MusiConecta.</p>
        <p class="mt-1 text-sm text-slate-600">Contacta directamente a {{ $local->dueno_nombre ?? 'su dueño' }}
            @if ($local->dueno_telefono) al {{ $local->dueno_telefono }} @endif
            @if ($local->dueno_email) o a <a class="text-marca-600 hover:underline" href="mailto:{{ $local->dueno_email }}">{{ $local->dueno_email }}</a>@endif.</p>
        <a href="{{ route('musico.locales') }}" class="btn btn-light mt-4">Volver</a>
    </div>
@elseif ($servicios->isEmpty())
    <div class="card mt-6 max-w-3xl">
        <p>Primero crea un servicio (por ejemplo, "Show en vivo") para poder proponerlo.</p>
        <a href="{{ route('musico.servicios.create') }}" class="btn btn-primary mt-4">Crear servicio</a>
    </div>
@else
<form method="POST" action="{{ route('musico.propuestas.store', $local) }}" class="card mt-6 max-w-3xl space-y-4" novalidate>
    @csrf
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="label" for="servicio_id">Servicio que ofreces</label>
            <select class="input" id="servicio_id" name="servicio_id">
                @foreach ($servicios as $s)
                    <option value="{{ $s->id }}" @selected(old('servicio_id') == $s->id)>{{ $s->nombre }} · {{ $s->proveedorNombre() }} · {{ dinero($s->precio_base) }} ({{ $s->duracion_horas + 0 }} h)</option>
                @endforeach
            </select>
            @error('servicio_id')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="tipo_evento_id">Tipo de evento</label>
            <select class="input" id="tipo_evento_id" name="tipo_evento_id">
                @foreach ($tiposEvento as $t)
                    <option value="{{ $t->id }}" @selected(old('tipo_evento_id', $tiposEvento->firstWhere('nombre', 'Bar / restaurante')?->id) == $t->id)>{{ $t->nombre }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="grid gap-4 sm:grid-cols-3">
        <div>
            <label class="label" for="fecha_evento">Fecha</label>
            <input class="input" type="date" id="fecha_evento" name="fecha_evento" min="{{ now()->toDateString() }}" value="{{ old('fecha_evento', now()->addDays(7)->toDateString()) }}">
            @error('fecha_evento')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="hora_inicio">Hora de inicio</label>
            <input class="input" type="time" id="hora_inicio" name="hora_inicio" value="{{ old('hora_inicio', '20:00') }}">
            @error('hora_inicio')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="horas">Horas</label>
            <input class="input" type="number" step="0.5" min="0.5" max="12" id="horas" name="horas" value="{{ old('horas', 2) }}">
            @error('horas')<p class="error">{{ $message }}</p>@enderror
        </div>
    </div>
    <div>
        <label class="label" for="mensaje">Mensaje para el dueño</label>
        <textarea class="input" id="mensaje" name="mensaje" rows="3" placeholder="Ej.: Tengo un show de música andina de 2 horas, ideal para viernes por la noche.">{{ old('mensaje') }}</textarea>
        @error('mensaje')<p class="error">{{ $message }}</p>@enderror
    </div>
    <p class="text-xs text-slate-500">Antes de enviarla se verifica que estés libre en esa fecha. Si el dueño acepta, se crea la contratación y se bloquea tu agenda.</p>
    <div class="flex gap-3">
        <button class="btn btn-primary">Enviar propuesta</button>
        <a href="{{ route('musico.locales') }}" class="btn btn-light">Cancelar</a>
    </div>
</form>
@endif
@endsection
