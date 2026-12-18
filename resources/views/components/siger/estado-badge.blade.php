@props([
    'clave' => null,
    'etiqueta' => null,
])

@php
    $clases = match ($clave) {
        'CONCLUIDO', 'AUTORIZADA', 'ACTIVO' => 'bg-emerald-100 text-emerald-800',
        'CANCELADO', 'RECHAZADA' => 'bg-red-100 text-red-800',
        'DEVUELTO_AREA', 'INFORMACION_REQUERIDA' => 'bg-amber-100 text-amber-800',
        'EN_ATENCION' => 'bg-indigo-100 text-indigo-800',
        'TURNADO', 'ENVIADA' => 'bg-cyan-100 text-cyan-800',
        'BORRADOR', 'INACTIVO' => 'bg-slate-100 text-slate-700',
        default => 'bg-siger-100 text-siger-800',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {$clases}"]) }}>
    {{ $etiqueta ?? $slot }}
</span>
