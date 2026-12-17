<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Impide actualizaciones o eliminaciones masivas (incluyendo activitylog:clean) sobre la bitácora.
 *
 * @extends Builder<RegistroBitacora>
 */
class RegistroBitacoraBuilder extends Builder
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        throw new LogicException('Los registros de la bitácora de auditoría son inalterables y no pueden modificarse.');
    }

    public function delete(): mixed
    {
        throw new LogicException('Los registros de la bitácora de auditoría son inalterables y no pueden eliminarse.');
    }

    public function forceDelete(): mixed
    {
        throw new LogicException('Los registros de la bitácora de auditoría son inalterables y no pueden eliminarse.');
    }
}
