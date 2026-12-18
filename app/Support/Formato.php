<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Formateo homologado de fechas y horas en las vistas de SIGER.
 */
class Formato
{
    public static function fecha(?CarbonInterface $fecha, string $vacio = '—'): string
    {
        return $fecha?->format('d/m/Y') ?? $vacio;
    }

    public static function fechaHora(?CarbonInterface $fecha, string $vacio = '—'): string
    {
        return $fecha?->format('d/m/Y H:i') ?? $vacio;
    }

    public static function fechaHoraAuditoria(?CarbonInterface $fecha, string $vacio = '—'): string
    {
        return $fecha?->format('d/m/Y H:i:s') ?? $vacio;
    }
}
