<div>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Notificaciones') }}
            </h2>
            <p class="text-xs text-slate-500 mt-0.5">
                Alertas operativas asociadas a tu cuenta. Al abrir un enlace se vuelven a verificar tus permisos.
            </p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <x-siger.kpi-card label="Total" :value="$resumen['total']" />
                <x-siger.kpi-card label="Pendientes" :value="$resumen['pendientes']" color="amber" />
                <x-siger.kpi-card label="Leídas" :value="$resumen['leidas']" color="emerald" />
            </div>

            <x-siger.mensajes :exito="$mensajeExito" :error="$mensajeError" />

            <div class="bg-white rounded-xl shadow-sm border border-slate-200">
                <div class="p-4 sm:p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:max-w-lg w-full">
                        <x-siger.select wire:model.live="estadoFiltro" class="w-full">
                            <option value="todas">Todas</option>
                            <option value="pendientes">Pendientes</option>
                            <option value="leidas">Leídas</option>
                        </x-siger.select>

                        <x-siger.select wire:model.live="tipoFiltro" class="w-full">
                            <option value="">Todos los tipos</option>
                            @foreach ($tipos as $clave => $etiqueta)
                                <option value="{{ $clave }}">{{ $etiqueta }}</option>
                            @endforeach
                        </x-siger.select>
                    </div>

                    @if ($resumen['pendientes'] > 0)
                        <button type="button"
                                wire:click="marcarTodasComoLeidas"
                                class="inline-flex items-center px-3 py-2 border border-slate-300 rounded-md text-xs font-medium text-slate-700 bg-white hover:bg-slate-50 transition">
                            Marcar todas como leídas
                        </button>
                    @endif
                </div>

                <div class="divide-y divide-slate-100">
                    @forelse ($notificaciones as $item)
                        <div class="p-4 sm:px-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 {{ $item->read_at === null ? 'bg-sky-50/40' : 'bg-white' }}">
                            <div class="space-y-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold text-sm text-slate-900">
                                        {{ $item->data['titulo'] ?? 'Notificación' }}
                                    </span>
                                    <x-siger.estado-badge
                                        :clave="$item->read_at === null ? 'ENVIADA' : 'BORRADOR'"
                                        :etiqueta="$item->read_at === null ? 'Pendiente' : 'Leída'" />
                                </div>
                                <p class="text-sm text-slate-700">
                                    {{ $item->data['mensaje'] ?? '' }}
                                </p>
                                <p class="text-xs text-slate-400">
                                    {{ \App\Support\Formato::fechaHora($item->created_at) }}
                                </p>
                            </div>

                            <div class="flex items-center gap-3 shrink-0">
                                @if (! empty($item->data['url']))
                                    <button type="button"
                                            wire:click="abrir('{{ $item->id }}')"
                                            class="inline-flex items-center px-3 py-1.5 rounded-md bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-700 transition">
                                        Abrir registro
                                    </button>
                                @endif

                                @if ($item->read_at === null)
                                    <button type="button"
                                            wire:click="marcarComoLeida('{{ $item->id }}')"
                                            class="text-xs font-semibold text-slate-600 hover:text-slate-900">
                                        Marcar leída
                                    </button>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="px-6 py-10 text-center text-sm text-slate-500">
                            No hay notificaciones con los filtros seleccionados.
                        </div>
                    @endforelse
                </div>

                <x-siger.paginacion :items="$notificaciones" />
            </div>
        </div>
    </div>
</div>
