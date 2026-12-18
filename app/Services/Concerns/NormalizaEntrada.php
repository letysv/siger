<?php

namespace App\Services\Concerns;

/**
 * Helpers compartidos para normalizar entradas opcionales antes de validar en servicios.
 */
trait NormalizaEntrada
{
    protected function textoOpcional(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }

    protected function enteroOpcional(mixed $valor): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return (int) $valor;
    }
}
