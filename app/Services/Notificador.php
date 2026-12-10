<?php

namespace App\Services;

use App\Models\Contratacion;
use App\Models\PropuestaLocal;
use App\Models\User;
use App\Notifications\Aviso;
use Illuminate\Support\Collection;

/**
 * Decide a quién avisar en cada paso del flujo de contratación y de las propuestas a locales.
 * Se llama desde los controladores (acciones de los usuarios), no desde los servicios,
 * para que los datos de demostración no generen miles de avisos.
 */
class Notificador
{
    /* ---------- Contrataciones ---------- */

    /** Cliente (o local) → músicos: nueva solicitud. */
    public function solicitudNueva(Contratacion $c): void
    {
        $this->aMusicos($c, 'Nueva solicitud de contratación',
            $c->cliente->name.' quiere contratar «'.$c->servicio->nombre.'» el '.$this->cuando($c).'. Tienes 48 horas para responder.', 'alerta');
    }

    /** Músico → cliente: aceptada o rechazada. */
    public function solicitudRespondida(Contratacion $c, bool $acepta): void
    {
        $acepta
            ? $this->aCliente($c, 'Solicitud aceptada', $c->servicio->proveedorNombre().' aceptó tocar el '.$this->cuando($c).'. Paga el anticipo para confirmar.', 'ok')
            : $this->aCliente($c, 'Solicitud rechazada', $c->servicio->proveedorNombre().' no puede tocar el '.$this->cuando($c).'. Puedes buscar otro músico.', 'error');
    }

    public function anticipoPagado(Contratacion $c): void
    {
        $this->aMusicos($c, 'Contratación confirmada', $c->cliente->name.' pagó el anticipo: la tocada del '.$this->cuando($c).' quedó confirmada.', 'ok');
    }

    public function saldoPagado(Contratacion $c): void
    {
        $this->aMusicos($c, 'Saldo pagado', $c->cliente->name.' pagó el saldo del '.$this->cuando($c).'. Ya puedes marcarla como realizada.', 'ok');
    }

    public function cancelada(Contratacion $c): void
    {
        $this->aMusicos($c, 'Contratación cancelada', $c->cliente->name.' canceló la tocada del '.$this->cuando($c).'. Tu agenda quedó libre.', 'error');
    }

    public function realizada(Contratacion $c): void
    {
        $this->aCliente($c, '¿Cómo estuvo la tocada?', 'La contratación con '.$c->servicio->proveedorNombre().' quedó realizada. Déjale una reseña.', 'info');
        foreach ($c->repartos()->with('musico.user')->get() as $r) {
            $r->musico->user?->notify(new Aviso('Pago repartido', 'Recibiste '.dinero($r->monto_neto, 2).' por la tocada del '.$this->cuando($c).'.',
                route('contrataciones.show', $c), 'ok'));
        }
    }

    public function resena(Contratacion $c, int $puntuacion): void
    {
        $this->aMusicos($c, 'Nueva reseña', $c->cliente->name.' te calificó con '.str_repeat('★', $puntuacion).' por la tocada del '.$this->cuando($c).'.', 'info');
    }

    /* ---------- Propuestas a locales ---------- */

    public function propuestaNueva(PropuestaLocal $p): void
    {
        $p->local->user?->notify(new Aviso('Nueva propuesta para tocar',
            $p->servicio->proveedorNombre().' propone «'.$p->servicio->nombre.'» el '.$p->fecha_evento->format('d/m/Y').' a las '.$p->hora_inicio.'.',
            route('local.panel'), 'alerta'));
    }

    public function propuestaRespondida(PropuestaLocal $p): void
    {
        $aceptada = $p->estado === PropuestaLocal::ACEPTADA;
        $p->musico->user->notify(new Aviso(
            $aceptada ? 'Propuesta aceptada' : 'Propuesta rechazada',
            $p->local->nombre.($aceptada ? ' aceptó' : ' rechazó').' tu propuesta del '.$p->fecha_evento->format('d/m/Y').'.'
                .($p->respuesta ? ' «'.$p->respuesta.'»' : '').($aceptada ? ' Tu agenda quedó bloqueada.' : ''),
            $aceptada ? route('contrataciones.show', $p->contratacion_id) : route('musico.solicitudes.index', ['filtro' => 'propuestas']),
            $aceptada ? 'ok' : 'error'));
    }

    public function propuestaRetirada(PropuestaLocal $p): void
    {
        $p->local->user?->notify(new Aviso('Propuesta retirada',
            $p->servicio->proveedorNombre().' retiró su propuesta del '.$p->fecha_evento->format('d/m/Y').'.', route('local.panel'), 'info'));
    }

    /* ---------- helpers ---------- */

    /** Todos los músicos que tocan (solista o integrantes de la banda). */
    private function aMusicos(Contratacion $c, string $titulo, string $mensaje, string $tipo): void
    {
        $usuarios = $c->servicio->musicosParticipantes()->map(fn ($m) => $m->user)->filter();
        $this->enviar($usuarios, new Aviso($titulo, $mensaje, route('contrataciones.show', $c), $tipo));
    }

    private function aCliente(Contratacion $c, string $titulo, string $mensaje, string $tipo): void
    {
        $c->cliente->notify(new Aviso($titulo, $mensaje, route('contrataciones.show', $c), $tipo));
    }

    private function enviar(Collection $usuarios, Aviso $aviso): void
    {
        $usuarios->each(fn (User $u) => $u->notify($aviso));
    }

    private function cuando(Contratacion $c): string
    {
        return $c->fecha_evento->format('d/m/Y').' a las '.substr($c->hora_inicio, 0, 5);
    }
}
