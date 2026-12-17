<div>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Bitácora de auditoría') }}
            </h2>
            <p class="text-xs text-slate-500 mt-0.5">
                Historial cronológico e inalterable de operaciones registradas en el sistema (RF-020).
            </p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white rounded-xl shadow-sm border border-slate-200">
                {{-- Filtros --}}
                <div class="p-4 sm:p-6 border-b border-slate-100 space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <x-input type="search"
                                 wire:model.live.debounce.300ms="buscar"
                                 placeholder="Buscar por descripción o usuario..."
                                 class="w-full text-sm" />

                        <select wire:model.live="moduloFiltro"
                                class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                            <option value="">Todos los módulos</option>
                            @foreach ($modulos as $clave => $etiqueta)
                                <option value="{{ $clave }}">{{ $etiqueta }}</option>
                            @endforeach
                        </select>

                        <select wire:model.live="eventoFiltro"
                                class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                            <option value="">Todos los eventos</option>
                            @foreach ($eventos as $clave => $etiqueta)
                                <option value="{{ $clave }}">{{ $etiqueta }}</option>
                            @endforeach
                        </select>

                        <select wire:model.live="usuarioFiltro"
                                class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                            <option value="">Todos los usuarios</option>
                            @foreach ($usuarios as $u)
                                <option value="{{ $u->id }}">{{ $u->name }}{{ $u->username ? " ({$u->username})" : '' }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:max-w-md w-full">
                            <div>
                                <label for="fecha_desde" class="block text-xs font-medium text-slate-600 mb-1">Desde</label>
                                <x-input id="fecha_desde" type="date" wire:model.live="fechaDesde" class="w-full text-sm" />
                            </div>
                            <div>
                                <label for="fecha_hasta" class="block text-xs font-medium text-slate-600 mb-1">Hasta</label>
                                <x-input id="fecha_hasta" type="date" wire:model.live="fechaHasta" class="w-full text-sm" />
                            </div>
                        </div>

                        <div class="flex items-center gap-3">
                            <span class="text-xs text-slate-500">
                                {{ number_format($registros->total()) }} registro(s)
                            </span>
                            <button type="button"
                                    wire:click="limpiarFiltros"
                                    class="inline-flex items-center px-3 py-2 border border-slate-300 rounded-md text-xs font-medium text-slate-700 bg-white hover:bg-slate-50 transition">
                                Restablecer filtros
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Tabla cronológica --}}
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-4 py-3 text-left">Fecha y hora</th>
                                <th class="px-4 py-3 text-left">Usuario</th>
                                <th class="px-4 py-3 text-left">Módulo</th>
                                <th class="px-4 py-3 text-left">Evento</th>
                                <th class="px-4 py-3 text-left">Entidad</th>
                                <th class="px-4 py-3 text-left">Descripción</th>
                                <th class="px-4 py-3 text-right">Detalle</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse ($registros as $registro)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-4 py-3 whitespace-nowrap text-xs text-slate-600">
                                        {{ $registro->created_at?->format('d/m/Y H:i:s') ?? '—' }}
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        @if ($registro->causer)
                                            <div class="font-medium text-slate-800">{{ $registro->causer->name ?? 'Usuario' }}</div>
                                            @if (! empty($registro->causer->username))
                                                <div class="text-xs text-slate-400">{{ $registro->causer->username }}</div>
                                            @endif
                                        @else
                                            <span class="text-xs text-slate-400 italic">Sistema</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-sky-50 text-sky-800 border border-sky-200">
                                            {{ $bitacoraService->etiquetaModulo($registro->log_name) }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-xs text-slate-700">
                                        {{ $bitacoraService->etiquetaEvento($registro->event, $registro->description) }}
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-xs text-slate-600">
                                        {{ $bitacoraService->etiquetaEntidad($registro->subject_type) }}
                                        @if ($registro->subject_id)
                                            <span class="text-slate-400">#{{ $registro->subject_id }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-slate-700 max-w-md truncate" title="{{ $registro->description }}">
                                        {{ $registro->description }}
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-right">
                                        <button type="button"
                                                wire:click="verDetalle({{ $registro->id }})"
                                                class="text-xs font-semibold text-indigo-600 hover:text-indigo-800">
                                            Ver detalle
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500">
                                        No se encontraron registros en la bitácora con los filtros seleccionados.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($registros->hasPages())
                    <div class="px-4 py-3 border-t border-slate-100">
                        {{ $registros->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Modal de detalle --}}
    <x-dialog-modal wire:model.live="modalDetalleAbierto" maxWidth="2xl">
        <x-slot name="title">
            Detalle de registro de bitácora
            @if ($registroModal)
                <span class="text-xs font-normal text-slate-500">#{{ $registroModal->id }}</span>
            @endif
        </x-slot>

        <x-slot name="content">
            @if ($registroModal)
                <div class="space-y-4 text-sm">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 rounded-lg p-3 border border-slate-200">
                        <div>
                            <span class="text-xs font-semibold text-slate-500 uppercase">Fecha y hora</span>
                            <p class="text-slate-800">{{ $registroModal->created_at?->format('d/m/Y H:i:s') ?? '—' }}</p>
                        </div>
                        <div>
                            <span class="text-xs font-semibold text-slate-500 uppercase">Responsable</span>
                            <p class="text-slate-800">
                                {{ $registroModal->causer?->name ?? 'Sistema' }}
                                @if (! empty($registroModal->causer?->username))
                                    <span class="text-xs text-slate-500">({{ $registroModal->causer->username }})</span>
                                @endif
                            </p>
                        </div>
                        <div>
                            <span class="text-xs font-semibold text-slate-500 uppercase">Módulo / Evento</span>
                            <p class="text-slate-800">
                                {{ $bitacoraService->etiquetaModulo($registroModal->log_name) }} ·
                                {{ $bitacoraService->etiquetaEvento($registroModal->event, $registroModal->description) }}
                            </p>
                        </div>
                        <div>
                            <span class="text-xs font-semibold text-slate-500 uppercase">Entidad afectada</span>
                            <p class="text-slate-800">
                                {{ $bitacoraService->etiquetaEntidad($registroModal->subject_type) }}
                                @if ($registroModal->subject_id)
                                    #{{ $registroModal->subject_id }}
                                @endif
                            </p>
                        </div>
                        <div class="sm:col-span-2">
                            <span class="text-xs font-semibold text-slate-500 uppercase">Descripción</span>
                            <p class="text-slate-800">{{ $registroModal->description }}</p>
                        </div>
                    </div>

                    @if ($detalleModal['cambios'] !== [])
                        <div>
                            <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-600 mb-2">
                                Cambios registrados
                            </h4>
                            <div class="overflow-x-auto border border-slate-200 rounded-lg">
                                <table class="min-w-full divide-y divide-slate-200 text-xs">
                                    <thead class="bg-slate-50 text-slate-600">
                                        <tr>
                                            <th class="px-3 py-2 text-left font-semibold">Campo</th>
                                            <th class="px-3 py-2 text-left font-semibold">Valor anterior</th>
                                            <th class="px-3 py-2 text-left font-semibold">Valor nuevo</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 bg-white">
                                        @foreach ($detalleModal['cambios'] as $cambio)
                                            <tr>
                                                <td class="px-3 py-2 font-medium text-slate-800">{{ $cambio['campo'] }}</td>
                                                <td class="px-3 py-2 text-slate-500 break-all">{{ $cambio['anterior'] }}</td>
                                                <td class="px-3 py-2 text-slate-900 font-medium break-all">{{ $cambio['nuevo'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    @if ($detalleModal['propiedades'] !== [])
                        <div>
                            <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-600 mb-2">
                                Información adicional
                            </h4>
                            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-2 bg-slate-50 rounded-lg p-3 border border-slate-200 text-xs">
                                @foreach ($detalleModal['propiedades'] as $etiqueta => $valor)
                                    <div>
                                        <dt class="font-semibold text-slate-500">{{ $etiqueta }}</dt>
                                        <dd class="text-slate-800 break-all">{{ $valor }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </div>
                    @endif

                    @if ($detalleModal['cambios'] === [] && $detalleModal['propiedades'] === [])
                        <p class="text-xs text-slate-500 italic">
                            Este registro no contiene propiedades adicionales.
                        </p>
                    @endif
                </div>
            @endif
        </x-slot>

        <x-slot name="footer">
            <x-secondary-button wire:click="cerrarDetalle">
                Cerrar
            </x-secondary-button>
        </x-slot>
    </x-dialog-modal>
</div>
