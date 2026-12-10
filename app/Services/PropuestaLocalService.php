<?php

namespace App\Services;

use App\Exceptions\ReglaNegocioException;
use App\Models\Local;
use App\Models\Musico;
use App\Models\PropuestaLocal;
use App\Models\Servicio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Propuestas de músicos para tocar en un local.
 *   músico propone → dueño del local acepta (se crea la contratación ya aceptada, con el local como cliente)
 *                  → o rechaza.
 * El otro sentido (el local contrata a un músico) usa el flujo normal de contratación.
 */
class PropuestaLocalService
{
    public function __construct(private ContratacionService $contrataciones, private AgendaService $agenda)
    {
    }

    /** Servicios con los que el músico puede proponerse: los suyos como solista y los de las bandas que lidera. */
    public function serviciosDe(Musico $musico): Collection
    {
        return Servicio::with(['tipo', 'banda'])
            ->where('activo', true)
            ->where(fn ($q) => $q->where('musico_id', $musico->id)
                ->orWhereIn('banda_id', $musico->bandasLideradas()->pluck('id')))
            ->orderBy('nombre')
            ->get();
    }

    /** @param array{servicio_id:int, tipo_evento_id:int, fecha_evento:string, hora_inicio:string, horas:float|string, mensaje:?string} $datos */
    public function proponer(Musico $musico, Local $local, array $datos): PropuestaLocal
    {
        if (! $local->activo || ! $local->user_id) {
            throw new ReglaNegocioException('Este local todavía no tiene cuenta en MusiConecta; contacta al dueño por teléfono o correo.');
        }

        $servicio = $this->serviciosDe($musico)->firstWhere('id', (int) $datos['servicio_id']);
        if (! $servicio) {
            throw new ReglaNegocioException('Solo puedes proponer tus servicios o los de una banda que lideras.');
        }
        if ($servicio->esDeBanda() && ! $servicio->banda->porcentajesValidos()) {
            throw new ReglaNegocioException('La banda todavía no tiene definidos sus porcentajes de pago (deben sumar 100 %).');
        }

        $horas = (float) $datos['horas'];
        $inicio = Carbon::parse($datos['fecha_evento'].' '.$datos['hora_inicio']);
        if ($inicio->isPast()) {
            throw new ReglaNegocioException('La fecha propuesta debe ser futura.');
        }

        // No se propone una fecha en la que el músico (o algún integrante) ya está ocupado.
        $disp = $this->agenda->mensajeDisponibilidad($servicio, $inicio, $inicio->copy()->addMinutes((int) round($horas * 60)));
        if (! $disp['disponible']) {
            throw new ReglaNegocioException($disp['mensaje']);
        }

        $repetida = $local->propuestas()->where('servicio_id', $servicio->id)->where('estado', PropuestaLocal::PENDIENTE)
            ->whereDate('fecha_evento', $datos['fecha_evento'])->where('hora_inicio', $datos['hora_inicio'])->exists();
        if ($repetida) {
            throw new ReglaNegocioException('Ya enviaste esta misma propuesta a '.$local->nombre.' y está pendiente.');
        }

        return $local->propuestas()->create([
            'musico_id' => $musico->id,
            'servicio_id' => $servicio->id,
            'tipo_evento_id' => $datos['tipo_evento_id'],
            'fecha_evento' => $datos['fecha_evento'],
            'hora_inicio' => $datos['hora_inicio'],
            'horas' => $horas,
            'mensaje' => $datos['mensaje'] ?? null,
        ]);
    }

    /**
     * El dueño acepta: se crea la contratación (el local es el cliente y el lugar del evento),
     * queda aceptada porque el músico ya se ofreció, y se bloquea su agenda. El local paga el anticipo como cualquier cliente.
     */
    public function aceptar(PropuestaLocal $propuesta): void
    {
        $this->verificarPendiente($propuesta);
        $propuesta->loadMissing('local.user', 'servicio');
        $local = $propuesta->local;

        DB::transaction(function () use ($propuesta, $local) {
            $contratacion = $this->contrataciones->solicitar($local->user, $propuesta->servicio, [
                'tipo_evento_id' => $propuesta->tipo_evento_id,
                'ciudad_id' => $local->ciudad_id,
                'local_id' => $local->id,
                'fecha_evento' => $propuesta->fecha_evento->toDateString(),
                'hora_inicio' => $propuesta->hora_inicio,
                'horas' => $propuesta->horas,
                'direccion' => $local->direccion,
            ]);
            $this->contrataciones->responder($contratacion, true);

            $propuesta->update(['estado' => PropuestaLocal::ACEPTADA, 'contratacion_id' => $contratacion->id, 'respondida_en' => now()]);
        });
    }

    public function rechazar(PropuestaLocal $propuesta, ?string $respuesta = null): void
    {
        $this->verificarPendiente($propuesta);
        $propuesta->update(['estado' => PropuestaLocal::RECHAZADA, 'respuesta' => $respuesta, 'respondida_en' => now()]);
    }

    /** El músico retira su propuesta mientras sigue pendiente. */
    public function cancelar(PropuestaLocal $propuesta): void
    {
        $this->verificarPendiente($propuesta);
        $propuesta->update(['estado' => PropuestaLocal::CANCELADA]);
    }

    private function verificarPendiente(PropuestaLocal $propuesta): void
    {
        if (! $propuesta->estaPendiente()) {
            throw new ReglaNegocioException('Esta propuesta ya fue '.$propuesta->estado.'.');
        }
    }
}
