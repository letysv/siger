<div class="relative ms-3">
    <x-dropdown align="right" width="80" contentClasses="p-0 bg-white overflow-hidden">
        <x-slot name="trigger">
            <button type="button"
                    class="relative inline-flex items-center justify-center p-2 rounded-md text-gray-500 hover:text-gray-700 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 transition"
                    title="Notificaciones">
                <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                </svg>

                @if ($pendientesCount > 0)
                    <span class="absolute top-0.5 right-0.5 inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 text-[10px] font-bold leading-none text-white bg-red-600 rounded-full">
                        {{ $pendientesCount > 99 ? '99+' : $pendientesCount }}
                    </span>
                @endif
            </button>
        </x-slot>

        <x-slot name="content">
            <div class="w-80">
                <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wide text-slate-600">
                        Notificaciones
                    </span>
                    <span class="text-[11px] text-slate-500">
                        {{ $pendientesCount }} pendiente(s)
                    </span>
                </div>

                <div class="divide-y divide-slate-100 max-h-80 overflow-y-auto">
                    @forelse ($recientes as $item)
                        <div class="px-4 py-3 hover:bg-slate-50 transition">
                            <button type="button"
                                    wire:click="abrir('{{ $item->id }}')"
                                    class="text-left w-full block">
                                <p class="text-xs font-semibold text-slate-800">
                                    {{ $item->data['titulo'] ?? 'Notificación' }}
                                </p>
                                <p class="text-xs text-slate-600 mt-0.5 line-clamp-2">
                                    {{ $item->data['mensaje'] ?? '' }}
                                </p>
                                <p class="text-[11px] text-slate-400 mt-1">
                                    {{ \App\Support\Formato::fechaHora($item->created_at) }}
                                </p>
                            </button>
                        </div>
                    @empty
                        <div class="px-4 py-6 text-center text-xs text-slate-500">
                            No tienes notificaciones pendientes.
                        </div>
                    @endforelse
                </div>

                <div class="px-4 py-2 bg-slate-50 border-t border-slate-100 text-center">
                    <a href="{{ route('notificaciones.index') }}" class="text-xs font-semibold text-indigo-600 hover:text-indigo-800">
                        Ver todas las notificaciones
                    </a>
                </div>
            </div>
        </x-slot>
    </x-dropdown>
</div>
