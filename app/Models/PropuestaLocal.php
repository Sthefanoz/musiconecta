<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Propuesta de un músico para tocar en un local.
 *
 * @property \Illuminate\Support\Carbon $fecha_evento
 * @property \Illuminate\Support\Carbon|null $respondida_en
 */
class PropuestaLocal extends Model
{
    public const PENDIENTE = 'pendiente';
    public const ACEPTADA = 'aceptada';
    public const RECHAZADA = 'rechazada';
    public const CANCELADA = 'cancelada';

    protected $table = 'propuestas_local';

    protected $fillable = ['local_id', 'musico_id', 'servicio_id', 'tipo_evento_id', 'fecha_evento', 'hora_inicio', 'horas',
        'mensaje', 'estado', 'respuesta', 'contratacion_id', 'respondida_en'];

    protected $attributes = ['estado' => self::PENDIENTE];

    protected function casts(): array
    {
        return ['fecha_evento' => 'date', 'horas' => 'float', 'respondida_en' => 'datetime'];
    }

    public function local(): BelongsTo
    {
        return $this->belongsTo(Local::class);
    }

    public function musico(): BelongsTo
    {
        return $this->belongsTo(Musico::class);
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class);
    }

    public function tipoEvento(): BelongsTo
    {
        return $this->belongsTo(TipoEvento::class);
    }

    public function contratacion(): BelongsTo
    {
        return $this->belongsTo(Contratacion::class);
    }

    public function inicio(): Carbon
    {
        return Carbon::parse($this->fecha_evento->toDateString().' '.$this->hora_inicio);
    }

    public function monto(): float
    {
        return $this->servicio->cotizar($this->horas);
    }

    public function estaPendiente(): bool
    {
        return $this->estado === self::PENDIENTE;
    }

    public function badge(): string
    {
        return match ($this->estado) {
            self::PENDIENTE => 'bg-amber-100 text-amber-800',
            self::ACEPTADA => 'bg-green-100 text-green-800',
            self::RECHAZADA => 'bg-red-100 text-red-800',
            default => 'bg-slate-200 text-slate-600',
        };
    }
}
