<?php

namespace App\Services;

use App\Models\Departamento;
use App\Models\Operativo;
use App\Models\Partida;
use App\Models\Servicio;
use App\Models\SolicitudMaterial;
use App\Models\User;
use App\Notifications\NotificacionSistema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Resuelve destinatarios activos y emite notificaciones nativas de Laravel tras commit (RF-021).
 */
class NotificacionService
{
    /**
     * @return array<string, string>
     */
    public function tipos(): array
    {
        return [
            'partida_turnada' => 'Partida turnada',
            'partida_returnada' => 'Partida re-turnada',
            'partida_regresada_direccion' => 'Partida regresada a Dirección',
            'operativo_asignado' => 'Operativo asignado',
            'operativo_sustituido' => 'Operativo sustituido',
            'partida_devuelta' => 'Partida devuelta al área',
            'partida_reanudada' => 'Partida reanudada',
            'partida_concluida' => 'Partida concluida',
            'partida_cancelada' => 'Partida cancelada',
            'material_enviado' => 'Solicitud de material enviada',
            'material_aclaracion' => 'Aclaración solicitada en material',
            'material_autorizado' => 'Solicitud de material autorizada',
            'material_rechazado' => 'Solicitud de material rechazada',
        ];
    }

    public function notificarPartidaTurnada(
        Partida $partida,
        Servicio $servicio,
        Departamento $destino,
        User $actor,
        bool $esReturnado = false,
        ?Departamento $origen = null,
    ): void {
        $tipo = $esReturnado ? 'partida_returnada' : 'partida_turnada';
        $titulo = $esReturnado ? 'Partida re-turnada' : 'Partida turnada';
        $ref = $this->referenciaPartida($partida, $servicio);
        $folioTexto = $partida->folio?->folio ? " (folio {$partida->folio->folio})" : '';

        $mensaje = $esReturnado
            ? "La {$ref}{$folioTexto} fue re-turnada".($origen ? " desde {$origen->siglas}" : '')." hacia {$destino->siglas}."
            : "La {$ref}{$folioTexto} fue turnada hacia {$destino->siglas}.";

        $url = $this->urlPartida($partida);

        DB::afterCommit(function () use ($destino, $actor, $tipo, $titulo, $mensaje, $servicio, $partida, $url): void {
            $destinatarios = $this->usuariosDepartamento($destino->id, ['Jefe', 'Recepción/Coordinador']);
            $this->enviar($destinatarios, $actor, new NotificacionSistema(
                tipo: $tipo,
                titulo: $titulo,
                mensaje: $mensaje,
                servicioId: $servicio->id,
                partidaId: $partida->id,
                url: $url,
            ));
        });
    }

    public function notificarPartidaRegresadaDireccion(
        Partida $partida,
        Servicio $servicio,
        User $actor,
        string $motivo,
    ): void {
        $ref = $this->referenciaPartida($partida, $servicio);
        $origen = $partida->departamento?->siglas ? " desde {$partida->departamento->siglas}" : '';
        $mensaje = "La {$ref} fue regresada a Dirección{$origen}. Motivo: {$motivo}";
        $url = $this->urlPartida($partida);

        DB::afterCommit(function () use ($actor, $mensaje, $servicio, $partida, $url): void {
            $destinatarios = $this->usuariosDireccion();
            $this->enviar($destinatarios, $actor, new NotificacionSistema(
                tipo: 'partida_regresada_direccion',
                titulo: 'Partida regresada a Dirección',
                mensaje: $mensaje,
                servicioId: $servicio->id,
                partidaId: $partida->id,
                url: $url,
            ));
        });
    }

    public function notificarOperativoAsignado(
        Partida $partida,
        Servicio $servicio,
        Operativo $operativo,
        User $actor,
    ): void {
        $ref = $this->referenciaPartida($partida, $servicio);
        $mensaje = "Se te asignó la atención de la {$ref}.";
        $url = $this->urlPartida($partida);
        $userId = $operativo->user_id;

        if ($userId === null) {
            return;
        }

        DB::afterCommit(function () use ($userId, $actor, $mensaje, $servicio, $partida, $url): void {
            $destinatarios = User::query()->whereKey($userId)->where('activo', true)->get();
            $this->enviar($destinatarios, $actor, new NotificacionSistema(
                tipo: 'operativo_asignado',
                titulo: 'Asignación operativa',
                mensaje: $mensaje,
                servicioId: $servicio->id,
                partidaId: $partida->id,
                url: $url,
            ));
        });
    }

    public function notificarOperativoSustituido(
        Partida $partida,
        Servicio $servicio,
        Operativo $operativoAnterior,
        Operativo $operativoNuevo,
        User $actor,
    ): void {
        $ref = $this->referenciaPartida($partida, $servicio);
        $url = $this->urlPartida($partida);
        $userAnteriorId = $operativoAnterior->user_id;
        $userNuevoId = $operativoNuevo->user_id;

        DB::afterCommit(function () use ($userAnteriorId, $userNuevoId, $actor, $ref, $servicio, $partida, $url): void {
            if ($userNuevoId !== null) {
                $nuevo = User::query()->whereKey($userNuevoId)->where('activo', true)->get();
                $this->enviar($nuevo, $actor, new NotificacionSistema(
                    tipo: 'operativo_sustituido',
                    titulo: 'Asignación operativa por sustitución',
                    mensaje: "Se te asignó la {$ref} por sustitución operativa.",
                    servicioId: $servicio->id,
                    partidaId: $partida->id,
                    url: $url,
                ));
            }

            if ($userAnteriorId !== null && $userAnteriorId !== $userNuevoId) {
                $anterior = User::query()->whereKey($userAnteriorId)->where('activo', true)->get();
                $this->enviar($anterior, $actor, new NotificacionSistema(
                    tipo: 'operativo_sustituido',
                    titulo: 'Asignación operativa finalizada',
                    mensaje: "Tu asignación en la {$ref} fue finalizada por sustitución.",
                    servicioId: $servicio->id,
                    partidaId: $partida->id,
                    url: $url,
                ));
            }
        });
    }

    public function notificarPartidaDevuelta(
        Partida $partida,
        Servicio $servicio,
        User $actor,
        string $observaciones,
    ): void {
        $ref = $this->referenciaPartida($partida, $servicio);
        $mensaje = "La {$ref} fue devuelta al área solicitante. Observaciones: {$observaciones}";
        $url = $this->urlPartida($partida);
        $registradorId = $servicio->usuario_id;

        DB::afterCommit(function () use ($actor, $registradorId, $mensaje, $servicio, $partida, $url): void {
            $destinatarios = $this->usuariosDireccion();
            if ($registradorId !== null) {
                $destinatarios = $destinatarios->merge(
                    User::query()->whereKey($registradorId)->where('activo', true)->get()
                );
            }

            $this->enviar($destinatarios, $actor, new NotificacionSistema(
                tipo: 'partida_devuelta',
                titulo: 'Partida devuelta al área',
                mensaje: $mensaje,
                servicioId: $servicio->id,
                partidaId: $partida->id,
                url: $url,
            ));
        });
    }

    /**
     * @param  list<int>  $operativoUserIds
     */
    public function notificarPartidaReanudada(
        Partida $partida,
        Servicio $servicio,
        User $actor,
        array $operativoUserIds = [],
    ): void {
        $ref = $this->referenciaPartida($partida, $servicio);
        $mensaje = "La {$ref} fue reanudada tras subsanar la devolución.";
        $url = $this->urlPartida($partida);
        $departamentoId = $partida->departamento_id;

        DB::afterCommit(function () use ($actor, $departamentoId, $operativoUserIds, $mensaje, $servicio, $partida, $url): void {
            $destinatarios = $departamentoId !== null
                ? $this->usuariosDepartamento($departamentoId, ['Jefe', 'Recepción/Coordinador'])
                : collect();

            if ($operativoUserIds !== []) {
                $destinatarios = $destinatarios->merge(
                    User::query()->whereIn('id', $operativoUserIds)->where('activo', true)->get()
                );
            }

            $this->enviar($destinatarios, $actor, new NotificacionSistema(
                tipo: 'partida_reanudada',
                titulo: 'Partida reanudada',
                mensaje: $mensaje,
                servicioId: $servicio->id,
                partidaId: $partida->id,
                url: $url,
            ));
        });
    }

    /**
     * @param  list<int>  $solicitantesMaterialIds
     */
    public function notificarPartidaConcluida(
        Partida $partida,
        Servicio $servicio,
        User $actor,
        array $solicitantesMaterialIds = [],
    ): void {
        $ref = $this->referenciaPartida($partida, $servicio);
        $mensaje = "La {$ref} fue concluida.";
        $url = $this->urlPartida($partida);

        DB::afterCommit(function () use ($actor, $solicitantesMaterialIds, $mensaje, $servicio, $partida, $url): void {
            $destinatarios = $this->usuariosDireccion();
            if ($solicitantesMaterialIds !== []) {
                $destinatarios = $destinatarios->merge(
                    User::query()->whereIn('id', $solicitantesMaterialIds)->where('activo', true)->get()
                );
            }

            $this->enviar($destinatarios, $actor, new NotificacionSistema(
                tipo: 'partida_concluida',
                titulo: 'Partida concluida',
                mensaje: $mensaje,
                servicioId: $servicio->id,
                partidaId: $partida->id,
                url: $url,
            ));
        });
    }

    /**
     * @param  list<int>  $operativoUserIds
     */
    public function notificarPartidaCancelada(
        Partida $partida,
        Servicio $servicio,
        User $actor,
        string $motivo,
        array $operativoUserIds = [],
    ): void {
        $ref = $this->referenciaPartida($partida, $servicio);
        $mensaje = "La {$ref} fue cancelada. Motivo: {$motivo}";
        $url = $this->urlPartida($partida);
        $departamentoId = $partida->departamento_id;

        DB::afterCommit(function () use ($actor, $departamentoId, $operativoUserIds, $mensaje, $servicio, $partida, $url): void {
            $destinatarios = $this->usuariosDireccion();
            if ($departamentoId !== null) {
                $destinatarios = $destinatarios->merge(
                    $this->usuariosDepartamento($departamentoId, ['Jefe'])
                );
            }
            if ($operativoUserIds !== []) {
                $destinatarios = $destinatarios->merge(
                    User::query()->whereIn('id', $operativoUserIds)->where('activo', true)->get()
                );
            }

            $this->enviar($destinatarios, $actor, new NotificacionSistema(
                tipo: 'partida_cancelada',
                titulo: 'Partida cancelada',
                mensaje: $mensaje,
                servicioId: $servicio->id,
                partidaId: $partida->id,
                url: $url,
            ));
        });
    }

    public function notificarMaterialEnviado(
        SolicitudMaterial $solicitud,
        Partida $partidaOriginal,
        Servicio $servicio,
        User $actor,
        bool $esReenvio = false,
    ): void {
        $ref = $this->referenciaPartida($partidaOriginal, $servicio);
        $titulo = $esReenvio ? 'Aclaración de solicitud de material' : 'Solicitud de material enviada';
        $mensaje = $esReenvio
            ? "Se respondió la aclaración de la solicitud de material #{$solicitud->id} ({$ref})."
            : "Se envió la solicitud de material #{$solicitud->id} para la {$ref}.";
        $url = $this->urlSolicitud($solicitud);

        DB::afterCommit(function () use ($actor, $titulo, $mensaje, $servicio, $partidaOriginal, $solicitud, $url): void {
            $destinatarios = $this->usuariosDireccion();
            $this->enviar($destinatarios, $actor, new NotificacionSistema(
                tipo: 'material_enviado',
                titulo: $titulo,
                mensaje: $mensaje,
                servicioId: $servicio->id,
                partidaId: $partidaOriginal->id,
                solicitudMaterialId: $solicitud->id,
                url: $url,
            ));
        });
    }

    public function notificarMaterialAclaracion(
        SolicitudMaterial $solicitud,
        Partida $partidaOriginal,
        Servicio $servicio,
        User $actor,
        string $observaciones,
    ): void {
        $ref = $this->referenciaPartida($partidaOriginal, $servicio);
        $mensaje = "Dirección solicitó aclaraciones en la solicitud de material #{$solicitud->id} ({$ref}): {$observaciones}";
        $url = $this->urlSolicitud($solicitud);
        $solicitanteId = $solicitud->usuario_solicitante_id;

        DB::afterCommit(function () use ($actor, $solicitanteId, $mensaje, $servicio, $partidaOriginal, $solicitud, $url): void {
            $destinatarios = User::query()->whereKey($solicitanteId)->where('activo', true)->get();
            $this->enviar($destinatarios, $actor, new NotificacionSistema(
                tipo: 'material_aclaracion',
                titulo: 'Aclaración solicitada en material',
                mensaje: $mensaje,
                servicioId: $servicio->id,
                partidaId: $partidaOriginal->id,
                solicitudMaterialId: $solicitud->id,
                url: $url,
            ));
        });
    }

    public function notificarMaterialAutorizado(
        SolicitudMaterial $solicitud,
        Partida $partidaOriginal,
        Partida $partidaAdq,
        Servicio $servicio,
        Departamento $departamentoAdq,
        User $actor,
    ): void {
        $refOrig = $this->referenciaPartida($partidaOriginal, $servicio);
        $refAdq = $this->referenciaPartida($partidaAdq, $servicio);
        $solicitanteId = $solicitud->usuario_solicitante_id;
        $urlSolicitud = $this->urlSolicitud($solicitud);
        $urlPartidaAdq = $this->urlPartida($partidaAdq);

        DB::afterCommit(function () use (
            $actor,
            $solicitanteId,
            $departamentoAdq,
            $solicitud,
            $partidaOriginal,
            $partidaAdq,
            $servicio,
            $refOrig,
            $refAdq,
            $urlSolicitud,
            $urlPartidaAdq,
        ): void {
            $jefe = User::query()->whereKey($solicitanteId)->where('activo', true)->get();
            $this->enviar($jefe, $actor, new NotificacionSistema(
                tipo: 'material_autorizado',
                titulo: 'Solicitud de material autorizada',
                mensaje: "Tu solicitud de material #{$solicitud->id} ({$refOrig}) fue autorizada y generó la {$refAdq} en {$departamentoAdq->siglas}.",
                servicioId: $servicio->id,
                partidaId: $partidaOriginal->id,
                solicitudMaterialId: $solicitud->id,
                url: $urlSolicitud,
            ));

            $adqUsers = $this->usuariosDepartamento($departamentoAdq->id, ['Jefe', 'Recepción/Coordinador']);
            $this->enviar($adqUsers, $actor, new NotificacionSistema(
                tipo: 'material_autorizado',
                titulo: 'Nueva partida de materiales ADQ',
                mensaje: "Se generó la {$refAdq} en {$departamentoAdq->siglas} desde la solicitud de material #{$solicitud->id}.",
                servicioId: $servicio->id,
                partidaId: $partidaAdq->id,
                solicitudMaterialId: $solicitud->id,
                url: $urlPartidaAdq,
            ));
        });
    }

    public function notificarMaterialRechazado(
        SolicitudMaterial $solicitud,
        Partida $partidaOriginal,
        Servicio $servicio,
        User $actor,
        string $motivo,
    ): void {
        $ref = $this->referenciaPartida($partidaOriginal, $servicio);
        $mensaje = "La solicitud de material #{$solicitud->id} ({$ref}) fue rechazada. Motivo: {$motivo}";
        $url = $this->urlSolicitud($solicitud);
        $solicitanteId = $solicitud->usuario_solicitante_id;

        DB::afterCommit(function () use ($actor, $solicitanteId, $mensaje, $servicio, $partidaOriginal, $solicitud, $url): void {
            $destinatarios = User::query()->whereKey($solicitanteId)->where('activo', true)->get();
            $this->enviar($destinatarios, $actor, new NotificacionSistema(
                tipo: 'material_rechazado',
                titulo: 'Solicitud de material rechazada',
                mensaje: $mensaje,
                servicioId: $servicio->id,
                partidaId: $partidaOriginal->id,
                solicitudMaterialId: $solicitud->id,
                url: $url,
            ));
        });
    }

    private function referenciaPartida(Partida $partida, Servicio $servicio): string
    {
        $oficio = $servicio->numero_oficio ? " (oficio {$servicio->numero_oficio})" : '';

        return "partida #{$partida->numero_partida} del expediente #{$servicio->id}{$oficio}";
    }

    private function urlPartida(Partida $partida): string
    {
        return route('partidas.index', [
            'expediente' => $partida->servicio_id,
            'partida' => $partida->id,
        ]);
    }

    private function urlSolicitud(SolicitudMaterial $solicitud): string
    {
        return route('solicitudes-materiales.index', [
            'solicitud' => $solicitud->id,
        ]);
    }

    /**
     * @return Collection<int, User>
     */
    private function usuariosDireccion(): Collection
    {
        return User::query()
            ->where('activo', true)
            ->role(['Super usuario', 'Administrador'])
            ->get();
    }

    /**
     * @param  list<string>  $roles
     * @return Collection<int, User>
     */
    private function usuariosDepartamento(int $departamentoId, array $roles): Collection
    {
        return User::query()
            ->where('activo', true)
            ->where('departamento_id', $departamentoId)
            ->role($roles)
            ->get();
    }

    /**
     * @param  Collection<int, User>  $destinatarios
     */
    private function enviar(Collection $destinatarios, User $actor, NotificacionSistema $notificacion): void
    {
        $filtrados = $destinatarios
            ->filter(fn (User $u): bool => $u->activo && (int) $u->id !== (int) $actor->id)
            ->unique('id')
            ->values();

        if ($filtrados->isNotEmpty()) {
            Notification::send($filtrados, $notificacion);
        }
    }
}
