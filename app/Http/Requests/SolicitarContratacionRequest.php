<?php

namespace App\Http\Requests;

use App\Support\Ubicacion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SolicitarContratacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->esCliente() || $this->user()?->esLocal();
    }

    /** Si contrata el dueño de un local, el evento es siempre en su local (no se confía en lo que envía el formulario). */
    protected function prepareForValidation(): void
    {
        $local = $this->user()?->esLocal() ? $this->user()->local?->loadMissing('ciudad') : null;
        if ($local) {
            $this->merge([
                'local_id' => $local->id,
                'ciudad_id' => $local->ciudad_id,
                'provincia_id' => $local->ciudad->provincia_id,
                'direccion' => $local->direccion,
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'tipo_evento_id' => ['required', 'exists:tipos_evento,id'],
            ...Ubicacion::reglas($this),
            // Opcional; si se elige, debe ser un local activo de la ciudad seleccionada.
            'local_id' => [
                'nullable', 'integer',
                Rule::exists('locales', 'id')->where('ciudad_id', (int) $this->input('ciudad_id'))->where('activo', true),
            ],
            'fecha_evento' => ['required', 'date', 'after_or_equal:today'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'horas' => ['required', 'numeric', 'min:0.5', 'max:12'],
            'direccion' => ['required', 'string', 'max:255'],
            'canciones' => ['nullable', 'array'],
            'canciones.*' => ['integer', 'exists:canciones,id'],
        ];
    }

    public function messages(): array
    {
        return Ubicacion::mensajes() + ['local_id.exists' => 'El local elegido no pertenece a la ciudad seleccionada.'];
    }

    public function attributes(): array
    {
        return [
            'tipo_evento_id' => 'tipo de evento',
            'ciudad_id' => 'ciudad',
            'fecha_evento' => 'fecha',
            'hora_inicio' => 'hora de inicio',
            'direccion' => 'dirección',
        ];
    }
}
