@props(['items'])

@if ($items->hasPages())
    <div {{ $attributes->merge(['class' => 'px-6 py-4 border-t border-slate-100']) }}>
        {{ $items->links() }}
    </div>
@endif
