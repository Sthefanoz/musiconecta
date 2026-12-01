<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Local;
use App\Models\Provincia;
use App\Support\Ubicacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Locales donde se puede tocar. Alimentan la comparativa "Dónde tocar" del Core:
 * cada contratación registra el local, y así se sabe qué géneros se tocan en cada uno a lo largo del tiempo.
 */
class LocalController extends Controller
{
    public function index(Request $request): View
    {
        $locales = Local::query()
            ->select('locales.*')
            ->with('ciudad.provincia')
            ->withCount('contrataciones')
            ->when($request->query('q'), fn ($q, $v) => $q->where('locales.nombre', 'like', "%{$v}%"))
            ->when($request->query('provincia_id'), fn ($q, $v) => $q->whereHas('ciudad', fn ($c) => $c->where('provincia_id', $v)))
            ->join('ciudades', 'ciudades.id', '=', 'locales.ciudad_id')
            ->orderBy('ciudades.nombre')->orderBy('locales.nombre')
            ->paginate(25)->withQueryString();

        return view('admin.locales.index', [
            'locales' => $locales,
            'provincias' => Provincia::orderBy('nombre')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.locales.form', ['local' => new Local]);
    }

    public function store(Request $request): RedirectResponse
    {
        $local = Local::create($this->validar($request));

        return redirect()->route('admin.locales.index')->with('ok', 'Se registró el local «'.$local->nombre.'».');
    }

    public function edit(Local $local): View
    {
        return view('admin.locales.form', ['local' => $local]);
    }

    public function update(Request $request, Local $local): RedirectResponse
    {
        $local->update($this->validar($request, $local));

        return redirect()->route('admin.locales.index')->with('ok', 'Se guardó «'.$local->nombre.'».');
    }

    /** Solo se elimina si no tiene contrataciones; si las tiene, conviene desactivarlo para conservar el historial. */
    public function destroy(Local $local): RedirectResponse
    {
        if ($local->contrataciones()->exists()) {
            return back()->with('error', 'No se puede eliminar «'.$local->nombre.'»: tiene contrataciones registradas que alimentan el Core. Puedes desactivarlo.');
        }

        $local->delete();

        return back()->with('ok', 'Se eliminó «'.$local->nombre.'».');
    }

    private function validar(Request $request, ?Local $local = null): array
    {
        $datos = $request->validate([
            'nombre' => [
                'required', 'string', 'max:150',
                Rule::unique('locales', 'nombre')->where('ciudad_id', (int) $request->input('ciudad_id'))->ignore($local?->id),
            ],
            'tipo' => ['required', Rule::in(Local::TIPOS)],
            'direccion' => ['required', 'string', 'max:255'],
            // Obligatoria: con ella se mide qué tan llena estuvo cada tocada (asistentes / capacidad).
            'capacidad' => ['required', 'integer', 'min:1', 'max:100000'],
            // Contacto del dueño / administrador del local (validado en el servidor).
            'dueno_nombre' => ['required', 'string', 'max:150'],
            'dueno_telefono' => ['required', 'regex:/^0\d{8,9}$/'],
            'dueno_email' => ['required', 'email:rfc', 'max:150'],
            'activo' => ['nullable', 'boolean'],
            ...Ubicacion::reglas($request),
        ], [
            'dueno_email.email' => 'El correo del dueño no es válido.',
            'nombre.unique' => 'Ya existe un local con ese nombre en esa ciudad.',
            'dueno_telefono.regex' => 'El teléfono debe empezar con 0 y tener 9 dígitos (fijo, ej.: 022345678) o 10 (celular, ej.: 0991234567).',
            ...Ubicacion::mensajes(),
        ]);

        unset($datos['provincia_id']);
        $datos['activo'] = $request->boolean('activo');

        return $datos;
    }
}
