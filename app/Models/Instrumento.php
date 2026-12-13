<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Instrumento que toca un músico. */
class Instrumento extends Model
{
    public const NIVELES = ['basico' => 'Básico', 'intermedio' => 'Intermedio', 'avanzado' => 'Avanzado'];

    /** Sugerencias para el formulario (el músico puede escribir otro). */
    public const SUGERIDOS = ['Guitarra', 'Charango', 'Quena', 'Zampoña', 'Requinto', 'Bajo', 'Batería', 'Piano', 'Teclado',
        'Violín', 'Trompeta', 'Saxofón', 'Acordeón', 'Percusión', 'Bombo', 'Voz'];

    protected $table = 'instrumentos';

    protected $fillable = ['musico_id', 'nombre', 'nivel', 'anios'];

    protected function casts(): array
    {
        return ['anios' => 'integer'];
    }

    public function musico(): BelongsTo
    {
        return $this->belongsTo(Musico::class);
    }

    public function nivelTexto(): string
    {
        return self::NIVELES[$this->nivel] ?? $this->nivel;
    }

    public function badge(): string
    {
        return match ($this->nivel) {
            'avanzado' => 'bg-emerald-100 text-emerald-700',
            'intermedio' => 'bg-sky-100 text-sky-700',
            default => 'bg-slate-100 text-slate-600',
        };
    }
}
