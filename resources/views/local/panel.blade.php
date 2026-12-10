@extends('layouts.app')
@section('title', 'Mi local')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="titulo">{{ $local->nombre }}</h1>
        <p class="subtitulo">{{ $local->tipo }} · {{ $local->direccion }} · {{ $local->ciudad->nombre }}, {{ $local->ciudad->provincia->nombre }} · aforo {{ $local->capacidad }} personas</p>
    </div>
    <a href="{{ route('home', ['ciudad_id' => $local->ciudad_id]) }}" class="btn btn-primary">Buscar músicos para contratar</a>
</div>

<div class="mt-6 grid gap-4 sm:grid-cols-3">
    <div class="card"><p class="text-sm text-slate-500">Propuestas por responder</p><p class="text-3xl font-bold text-amber-600">{{ $pendientes }}</p></div>
    <div class="card"><p class="text-sm text-slate-500">Próximos eventos en tu local</p><p class="text-3xl font-bold">{{ $eventos->count() }}</p></div>
    <div class="card"><p class="text-sm text-slate-500">Eventos realizados</p><p class="text-3xl font-bold text-green-700">{{ $realizados }}</p></div>
</div>

<div class="card mt-6 overflow-x-auto">
    <h2 class="text-lg font-bold">Propuestas de músicos</h2>
    <p class="text-sm text-slate-500">Músicos que quieren tocar en tu local. Al aceptar se crea la contratación (tú eres el cliente) y se bloquea la agenda del músico; luego pagas el anticipo para confirmarla.</p>
    <table class="tabla mt-3">
        <thead><tr><th>Fecha</th><th>Músico</th><th>Servicio</th><th>Evento</th><th class="text-right">Precio</th><th>Mensaje</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        @forelse ($propuestas as $p)
            <tr>
                <td class="whitespace-nowrap">{{ $p->fecha_evento->format('d/m/Y') }} {{ $p->hora_inicio }}</td>
                <td><a class="text-marca-600 hover:underline" href="{{ $p->servicio->esDeBanda() ? route('bandas.show', $p->servicio->banda) : route('musicos.show', $p->musico) }}">{{ $p->servicio->proveedorNombre() }}</a></td>
                <td>{{ $p->servicio->nombre }} · {{ $p->horas + 0 }} h</td>
                <td>{{ $p->tipoEvento->nombre }}</td>
                <td class="text-right font-medium">{{ dinero($p->monto()) }}</td>
                <td class="max-w-xs text-sm text-slate-600">{{ $p->mensaje ?: '—' }}</td>
                <td><span class="badge {{ $p->badge() }}">{{ ucfirst($p->estado) }}</span></td>
                <td>
                    @if ($p->estaPendiente())
                        <div class="flex gap-2">
                            <form method="POST" action="{{ route('local.propuestas.aceptar', $p) }}">@csrf <button class="btn btn-primary btn-sm">Aceptar</button></form>
                            <form method="POST" action="{{ route('local.propuestas.rechazar', $p) }}">@csrf <button class="btn btn-danger btn-sm">Rechazar</button></form>
                        </div>
                    @elseif ($p->contratacion_id)
                        <a href="{{ route('contrataciones.show', $p->contratacion_id) }}" class="btn btn-light btn-sm">Ver contratación</a>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="py-6 text-center text-slate-500">Aún no tienes propuestas. Los músicos te ven en su sección "Dónde tocar".</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="card mt-6 overflow-x-auto">
    <h2 class="text-lg font-bold">Próximos eventos en tu local</h2>
    <p class="text-sm text-slate-500">Incluye los músicos que contrataste y los eventos de otros clientes que eligieron tu local.</p>
    <table class="tabla mt-3">
        <thead><tr><th>Fecha</th><th>Músico</th><th>Servicio</th><th>Evento</th><th>Contratado por</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        @forelse ($eventos as $c)
            <tr>
                <td class="whitespace-nowrap">{{ $c->fecha_evento->format('d/m/Y') }} {{ substr($c->hora_inicio, 0, 5) }}</td>
                <td>{{ $c->servicio->proveedorNombre() }}</td>
                <td>{{ $c->servicio->nombre }}</td>
                <td>{{ $c->tipoEvento->nombre }}</td>
                <td>{{ $c->cliente_id === auth()->id() ? 'Tu local' : $c->cliente->name }}</td>
                <td><span class="badge {{ $c->estado->badge() }}">{{ $c->estado->label() }}</span></td>
                <td>
                    @if ($c->cliente_id === auth()->id())
                        <a href="{{ route('contrataciones.show', $c) }}" class="btn btn-light btn-sm">Ver detalle</a>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="py-6 text-center text-slate-500">No hay eventos programados.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
