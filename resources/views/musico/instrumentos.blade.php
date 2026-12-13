@extends('layouts.app')
@section('title', 'Mis instrumentos')

@section('content')
<h1 class="titulo">Mis instrumentos</h1>
<p class="subtitulo">Registra los instrumentos que tocas. Se muestran en tu perfil público para que los clientes sepan qué puedes ofrecer.</p>

<div class="mt-6 grid gap-6 lg:grid-cols-3">
    <div class="card lg:col-span-2">
        <h2 class="text-lg font-bold">Instrumentos registrados</h2>
        <table class="tabla mt-3">
            <thead><tr><th>Instrumento</th><th>Nivel</th><th class="text-right">Años</th><th></th></tr></thead>
            <tbody>
            @forelse ($instrumentos as $i)
                <tr>
                    <td class="font-medium">{{ $i->nombre }}</td>
                    <td><span class="badge {{ $i->badge() }}">{{ $i->nivelTexto() }}</span></td>
                    <td class="text-right">{{ $i->anios }}</td>
                    <td class="text-right">
                        <form method="POST" action="{{ route('musico.instrumentos.destroy', $i) }}">@csrf @method('DELETE')
                            <button class="text-xs text-red-600 hover:underline">Eliminar</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-6 text-center text-slate-500">Aún no registras instrumentos.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <form method="POST" action="{{ route('musico.instrumentos.store') }}" class="card h-fit space-y-4">
        @csrf
        <h2 class="text-lg font-bold">Agregar instrumento</h2>
        <div>
            <label class="label">Instrumento</label>
            <input class="input" name="nombre" list="sugeridos" value="{{ old('nombre') }}" maxlength="60" required placeholder="Ej.: Charango">
            <datalist id="sugeridos">
                @foreach (\App\Models\Instrumento::SUGERIDOS as $s)<option value="{{ $s }}">@endforeach
            </datalist>
            @error('nombre')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label">Nivel</label>
            <select class="input" name="nivel" required>
                @foreach (\App\Models\Instrumento::NIVELES as $valor => $texto)
                    <option value="{{ $valor }}" @selected(old('nivel', 'intermedio') === $valor)>{{ $texto }}</option>
                @endforeach
            </select>
            @error('nivel')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label">Años tocándolo</label>
            <input class="input" type="number" name="anios" value="{{ old('anios', 0) }}" min="0" max="80" required>
            @error('anios')<p class="error">{{ $message }}</p>@enderror
        </div>
        <button class="btn btn-primary">Agregar</button>
    </form>
</div>
@endsection
