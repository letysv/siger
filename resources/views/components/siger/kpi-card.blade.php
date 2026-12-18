@props([
    'label',
    'value',
    'color' => 'siger',
])

@php
    $colorTexto = match ($color) {
        'emerald' => 'text-emerald-700',
        'cyan' => 'text-cyan-700',
        'amber' => 'text-amber-600',
        'slate' => 'text-slate-600',
        'siger-accent' => 'text-siger-700',
        default => 'text-siger-900',
    };
@endphp

<div {{ $attributes->merge(['class' => 'bg-white rounded-xl shadow-sm border border-slate-200 p-4']) }}>
    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</p>
    <p class="mt-1 text-2xl font-extrabold {{ $colorTexto }}">{{ number_format((int) $value) }}</p>
    @if ($slot->isNotEmpty())
        <div class="text-[11px] text-slate-500 mt-0.5">{{ $slot }}</div>
    @endif
</div>
