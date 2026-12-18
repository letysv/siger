<?php

namespace App\Support\Reglas;

use App\Models\TipoServicio;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de validación compartidas para los campos base de una partida.
 */
class ReglasPartida
{
    /**
     * @return array<string, list<string>>
     */
    public static function base(
        bool $conceptoRequerido = true,
        bool $tipoServicioRequerido = false,
        bool $incluirDepartamento = true,
        bool $incluirObservaciones = true,
    ): array {
        $reglas = [
            'tipo_servicio_id' => [$tipoServicioRequerido ? 'required' : 'nullable', 'integer', 'exists:cat_tipo_servicios,id'],
            'concepto' => [$conceptoRequerido ? 'required' : 'nullable', 'string', 'max:2000'],
            'cantidad_solicitada' => ['nullable', 'numeric', 'min:0.01', 'max:99999999.99'],
            'unidad_medida' => ['nullable', 'string', 'max:100'],
        ];

        if ($incluirDepartamento) {
            $reglas['departamento_id'] = ['nullable', 'integer', 'exists:cat_departamentos,id'];
        }

        if ($incluirObservaciones) {
            $reglas['observaciones'] = ['nullable', 'string', 'max:2000'];
        }

        return $reglas;
    }

    public static function validarTipoServicioYCantidad(
        ?int $tipoServicioId,
        mixed $cantidadSolicitada,
        ?string $unidadMedida,
    ): void {
        if ($tipoServicioId === null) {
            return;
        }

        $tipo = TipoServicio::findOrFail($tipoServicioId);
        if (! $tipo->activo) {
            throw ValidationException::withMessages([
                'tipo_servicio_id' => 'El tipo de servicio seleccionado está inactivo.',
            ]);
        }

        if ($tipo->requiere_cantidad) {
            if ($cantidadSolicitada === null || (float) $cantidadSolicitada <= 0) {
                throw ValidationException::withMessages([
                    'cantidad_solicitada' => 'Este tipo de servicio requiere capturar una cantidad solicitada mayor a cero.',
                ]);
            }

            if ($unidadMedida === null || trim($unidadMedida) === '') {
                throw ValidationException::withMessages([
                    'unidad_medida' => 'Este tipo de servicio requiere capturar la unidad de medida.',
                ]);
            }
        }
    }
}
