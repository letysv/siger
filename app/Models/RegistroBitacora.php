<?php

namespace App\Models;

use Illuminate\Database\Query\Builder as QueryBuilder;
use LogicException;
use Spatie\Activitylog\Models\Activity;

/**
 * Modelo inalterable para los registros de bitácora de auditoría (RF-020).
 */
class RegistroBitacora extends Activity
{
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Los registros de la bitácora de auditoría son inalterables y no pueden modificarse.');
        });

        static::deleting(function (): void {
            throw new LogicException('Los registros de la bitácora de auditoría son inalterables y no pueden eliminarse.');
        });
    }

    /**
     * @param  QueryBuilder  $query
     */
    public function newEloquentBuilder($query): RegistroBitacoraBuilder
    {
        return new RegistroBitacoraBuilder($query);
    }
}
