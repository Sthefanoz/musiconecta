{{-- Marcar como realizada. Si fue en un local registrado, pide la asistencia (validada en el servidor contra la capacidad). --}}
<form method="POST" action="{{ route('musico.solicitudes.realizada', $c) }}" class="flex flex-wrap items-center gap-2">
    @csrf
    @if ($c->local)
        <input class="input w-28 py-1.5 text-xs" type="number" name="asistentes" min="0" max="{{ $c->local->capacidad }}"
               placeholder="Asistentes" title="Personas que asistieron (capacidad: {{ $c->local->capacidad }})" required>
        <span class="text-xs text-slate-400">/ {{ $c->local->capacidad }}</span>
    @endif
    <button class="btn btn-success btn-sm">{{ $texto ?? 'Marcar realizada' }}</button>
</form>
