<?php

namespace App\Policies\Concerns;

use App\Models\Partida;
use App\Models\Servicio;
use App\Models\User;

trait ChecksHelpDeskAccess
{
    public function before(User $user, string $ability): ?bool
    {
        return $user->activo ? null : false;
    }

    protected function permits(User $user, string $permission): bool
    {
        return $user->activo && $user->checkPermissionTo($permission, 'web');
    }

    protected function generalAccess(User $user): bool
    {
        return $user->hasAnyRole(['Super usuario', 'Administrador']);
    }

    protected function centralReceptionAccess(User $user): bool
    {
        return $user->esRecepcionCentral();
    }

    protected function departmentAccess(User $user, Partida $partida): bool
    {
        return ! $user->esRecepcionCentral()
            && $user->departamento_id !== null
            && $user->hasAnyRole(['Jefe', 'Recepción/Coordinador'])
            && Partida::whereKey($partida->getKey())
                ->where('departamento_id', $user->departamento_id)->exists();
    }

    protected function assignedAccess(User $user, Partida $partida): bool
    {
        return $user->hasRole('Operativo')
            && $partida->asignaciones()->where('activo', true)
                ->whereNull('fecha_finalizacion')
                ->whereHas('operativo', fn ($query) => $query->where('user_id', $user->id))
                ->exists();
    }

    protected function readableDepartmentAccess(User $user, Partida $partida): bool
    {
        if ($user->esRecepcionCentral()
            || $user->departamento_id === null
            || ! $user->hasAnyRole(['Jefe', 'Recepción/Coordinador'])) {
            return false;
        }

        return Partida::whereKey($partida->getKey())
            ->where('departamento_id', $user->departamento_id)
            ->where(function ($query) use ($user): void {
                $query->whereNotNull('servicio_folio_id')
                    ->orWhereHas('estado', fn ($estado) => $estado->where('clave', '!=', 'REGISTRADO'));

                if ($user->hasRole('Recepción/Coordinador')) {
                    $query->orWhereHas('servicio', fn ($servicio) => $servicio->where('es_via_rapida', true));
                }
            })
            ->exists();
    }

    protected function canReadPartida(User $user, Partida $partida): bool
    {
        if ($this->generalAccess($user)
            || $this->readableDepartmentAccess($user, $partida)
            || $this->assignedAccess($user, $partida)) {
            return true;
        }

        if ($this->centralReceptionAccess($user)) {
            return Partida::whereKey($partida->getKey())
                ->where(function ($query) use ($user): void {
                    $query->whereNull('departamento_id')
                        ->orWhereHas('servicio', fn ($servicio) => $servicio->where('usuario_id', $user->id));
                })
                ->exists();
        }

        return false;
    }

    protected function canReadServicio(User $user, Servicio $servicio): bool
    {
        if ($this->generalAccess($user)) {
            return true;
        }

        if ($this->centralReceptionAccess($user)) {
            return (int) $servicio->usuario_id === (int) $user->id
                || $servicio->partidas()->whereNull('departamento_id')->exists();
        }

        return $servicio->partidas()->where(function ($query) use ($user): void {
            $query->whereRaw('1 = 0');

            if ($user->departamento_id !== null
                && $user->hasAnyRole(['Jefe', 'Recepción/Coordinador'])) {
                $query->orWhere(function ($deptQuery) use ($user): void {
                    $deptQuery->where('departamento_id', $user->departamento_id)
                        ->where(function ($visibilidad) use ($user): void {
                            $visibilidad->whereNotNull('servicio_folio_id')
                                ->orWhereHas('estado', fn ($estado) => $estado->where('clave', '!=', 'REGISTRADO'));

                            if ($user->hasRole('Recepción/Coordinador')) {
                                $visibilidad->orWhereHas('servicio', fn ($s) => $s->where('es_via_rapida', true));
                            }
                        });
                });
            }

            if ($user->hasRole('Operativo')) {
                $query->orWhereHas('asignaciones', function ($assignments) use ($user): void {
                    $assignments->where('activo', true)->whereNull('fecha_finalizacion')
                        ->whereHas('operativo', fn ($operatives) => $operatives->where('user_id', $user->id));
                });
            }
        })->exists();
    }

    protected function stateIs(Partida $partida, array $states): bool
    {
        return Partida::whereKey($partida->getKey())
            ->whereHas('estado', fn ($query) => $query->whereIn('clave', $states))->exists();
    }
}
