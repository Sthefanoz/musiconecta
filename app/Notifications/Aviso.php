<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Aviso dentro de la app (campana de la barra superior). Se guarda en la tabla `notifications`. */
class Aviso extends Notification
{
    public function __construct(
        public string $titulo,
        public string $mensaje,
        public string $url,
        public string $tipo = 'info',   // info | ok | alerta | error
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['titulo' => $this->titulo, 'mensaje' => $this->mensaje, 'url' => $this->url, 'tipo' => $this->tipo];
    }
}
