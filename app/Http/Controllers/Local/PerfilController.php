<?php

namespace App\Http\Controllers\Local;

use App\Http\Controllers\Controller;
use App\Models\Local;
use App\Support\Ubicacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** El dueño registra o actualiza los datos de su local. El contacto del dueño se toma de su cuenta. */
class PerfilController extends Controller
{
    public function edit(Request $request): View
    {
        return view('local.perfil', ['local' => $request->user()->local ?? new Local]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $local = $user->local;

        $datos = $request->validate([
            'nombre' => [
                'required', 'string', 'max:150',
                Rule::unique('locales', 'nombre')->where('ciudad_id', (int) $request->input('ciudad_id'))->ignore($local?->id),
            ],
            'tipo' => ['required', Rule::in(Local::TIPOS)],
            'direccion' => ['required', 'string', 'max:255'],
            'capacidad' => ['required', 'integer', 'min:1', 'max:100000'],
            'telefono' => ['required', 'regex:/^0\d{8,9}$/'],
            ...Ubicacion::reglas($request),
        ], [
            'nombre.unique' => 'Ya existe un local con ese nombre en esa ciudad.',
            'telefono.regex' => 'El teléfono debe empezar con 0 y tener 9 dígitos (fijo) o 10 (celular).',
            ...Ubicacion::mensajes(),
        ], ['capacidad' => 'aforo']);

        $user->update(['telefono' => $datos['telefono']]);

        $valores = [
            'ciudad_id' => $datos['ciudad_id'],
            'nombre' => $datos['nombre'],
            'tipo' => $datos['tipo'],
            'direccion' => $datos['direccion'],
            'capacidad' => $datos['capacidad'],
            'dueno_nombre' => $user->name,
            'dueno_telefono' => $datos['telefono'],
            'dueno_email' => $user->email,
        ];

        if ($local) {
            $local->update($valores);
        } else {
            $user->setRelation('local', $user->local()->create($valores));
        }

        return redirect()->route('local.panel')->with('ok', $local ? 'Datos del local actualizados.' : '¡Tu local ya está en MusiConecta! Los músicos pueden proponerte tocar.');
    }
}
