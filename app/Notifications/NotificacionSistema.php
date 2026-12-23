<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Notificación visual persistida exclusivamente en la tabla nativa notifications (RF-021).
 */
class NotificacionSistema extends Notification
{
    public function __construct(
        public readonly string $tipo,
        public readonly string $titulo,
        public readonly string $mensaje,
        public readonly ?int $servicioId = null,
        public readonly ?int $partidaId = null,
        public readonly ?int $solicitudMaterialId = null,
        public readonly ?string $url = null,
        public readonly ?string $fechaEvento = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'tipo' => $this->tipo,
            'titulo' => $this->titulo,
            'mensaje' => $this->mensaje,
            'servicio_id' => $this->servicioId,
            'partida_id' => $this->partidaId,
            'solicitud_material_id' => $this->solicitudMaterialId,
            'url' => $this->url,
            'fecha_evento' => $this->fechaEvento ?? now()->toIso8601String(),
        ];
    }
}
