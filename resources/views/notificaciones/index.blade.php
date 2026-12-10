@extends('layouts.app')
@section('title', 'Notificaciones')

@section('content')
@php
    $estilos = [
        'ok' => ['✔', 'bg-green-100 text-green-700'],
        'alerta' => ['!', 'bg-amber-100 text-amber-700'],
        'error' => ['✕', 'bg-red-100 text-red-700'],
        'info' => ['i', 'bg-sky-100 text-sky-700'],
    ];
@endphp
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="titulo">Notificaciones</h1>
        <p class="subtitulo">Avisos de tus solicitudes, contrataciones, pagos y propuestas.</p>
    </div>
    @if (auth()->user()->unreadNotifications()->exists())
        <form method="POST" action="{{ route('notificaciones.leer-todas') }}">@csrf <button class="btn btn-light">Marcar todas como leídas</button></form>
    @endif
</div>

<div class="card mt-6 divide-y divide-slate-100 p-0">
    @forelse ($notificaciones as $n)
        @php [$icono, $color] = $estilos[$n->data['tipo'] ?? 'info'] ?? $estilos['info']; @endphp
        <a href="{{ route('notificaciones.abrir', $n->id) }}" @class(['flex items-start gap-4 px-6 py-4 hover:bg-slate-50', 'bg-marca-50/60' => ! $n->read_at])>
            <span class="flex size-9 shrink-0 items-center justify-center rounded-full text-sm font-bold {{ $color }}">{{ $icono }}</span>
            <span class="flex-1">
                <span class="flex items-center gap-2 font-semibold">
                    {{ $n->data['titulo'] }}
                    @unless ($n->read_at)<span class="size-2 rounded-full bg-marca-600"></span>@endunless
                </span>
                <span class="block text-sm text-slate-600">{{ $n->data['mensaje'] }}</span>
            </span>
            <span class="whitespace-nowrap text-xs text-slate-400">{{ $n->created_at->diffForHumans() }}</span>
        </a>
    @empty
        <p class="px-6 py-10 text-center text-slate-500">No tienes notificaciones todavía.</p>
    @endforelse
</div>
<div class="mt-4">{{ $notificaciones->links() }}</div>
@endsection
