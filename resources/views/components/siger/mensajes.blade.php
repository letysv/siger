@props([
    'exito' => null,
    'error' => null,
])

@if ($exito)
    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 flex items-center justify-between gap-3">
        <span>{{ $exito }}</span>
        <button type="button" wire:click="$set('mensajeExito', null)" class="text-emerald-600 hover:text-emerald-800 font-semibold text-xs">
            Cerrar
        </button>
    </div>
@endif

@if ($error)
    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 flex items-center justify-between gap-3">
        <span>{{ $error }}</span>
        <button type="button" wire:click="$set('mensajeError', null)" class="text-red-600 hover:text-red-800 font-semibold text-xs">
            Cerrar
        </button>
    </div>
@endif
