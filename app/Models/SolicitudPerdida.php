<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Demanda no atendida: un cliente quiso contratar pero la agenda estaba ocupada.
 *
 * @property \Illuminate\Support\Carbon $fecha_evento
 */
class SolicitudPerdida extends Model
{
    protected $table = 'solicitudes_perdidas';

    protected $fillable = [
        'servicio_id', 'cliente_id', 'tipo_evento_id', 'fecha_evento', 'hora_inicio', 'horas',
        'monto_estimado', 'motivo', 'ocupado_por_contratacion_id',
    ];

    protected function casts(): array
    {
        return ['fecha_evento' => 'date', 'horas' => 'float', 'monto_estimado' => 'decimal:2'];
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cliente_id');
    }

    public function ocupadoPor(): BelongsTo
    {
        return $this->belongsTo(Contratacion::class, 'ocupado_por_contratacion_id');
    }
}
