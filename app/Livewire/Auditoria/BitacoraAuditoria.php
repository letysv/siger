<?php

namespace App\Livewire\Auditoria;

use App\Models\RegistroBitacora;
use App\Models\User;
use App\Services\BitacoraService;
use App\Support\WindowedPaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class BitacoraAuditoria extends Component
{
    use WithPagination;

    public string $buscar = '';

    public string $moduloFiltro = '';

    public string $eventoFiltro = '';

    public string $usuarioFiltro = '';

    public string $fechaDesde = '';

    public string $fechaHasta = '';

    public bool $modalDetalleAbierto = false;

    public ?int $registroSeleccionadoId = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', RegistroBitacora::class);
        $this->restablecerRangoPorDefecto();
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    public function updatedModuloFiltro(): void
    {
        $this->resetPage();
    }

    public function updatedEventoFiltro(): void
    {
        $this->resetPage();
    }

    public function updatedUsuarioFiltro(): void
    {
        $this->resetPage();
    }

    public function updatedFechaDesde(): void
    {
        $this->resetPage();
    }

    public function updatedFechaHasta(): void
    {
        $this->resetPage();
    }

    public function limpiarFiltros(): void
    {
        $this->buscar = '';
        $this->moduloFiltro = '';
        $this->eventoFiltro = '';
        $this->usuarioFiltro = '';
        $this->restablecerRangoPorDefecto();
        $this->resetPage();
    }

    public function verDetalle(int $registroId, BitacoraService $bitacoraService): void
    {
        Gate::authorize('viewAny', RegistroBitacora::class);

        $registro = $bitacoraService->detalle($registroId);
        abort_if($registro === null, 404);
        Gate::authorize('view', $registro);

        $this->registroSeleccionadoId = $registro->id;
        $this->modalDetalleAbierto = true;
    }

    public function cerrarDetalle(): void
    {
        $this->modalDetalleAbierto = false;
        $this->registroSeleccionadoId = null;
    }

    public function render(BitacoraService $bitacoraService): View
    {
        Gate::authorize('viewAny', RegistroBitacora::class);

        $query = $bitacoraService->queryFiltrada([
            'buscar' => $this->buscar,
            'log_name' => $this->moduloFiltro,
            'event' => $this->eventoFiltro,
            'causer_id' => $this->usuarioFiltro,
            'fecha_desde' => $this->fechaDesde,
            'fecha_hasta' => $this->fechaHasta,
        ]);

        $registros = WindowedPaginator::paginate($query, (int) config('siger.paginacion.por_pagina', 12));

        $registroModal = $this->registroSeleccionadoId !== null
            ? $bitacoraService->detalle($this->registroSeleccionadoId)
            : null;

        if ($registroModal !== null) {
            Gate::authorize('view', $registroModal);
        }

        $detalleModal = $registroModal !== null
            ? $bitacoraService->formatearDetalle($registroModal)
            : ['cambios' => [], 'propiedades' => []];

        $usuarios = User::query()
            ->select(['id', 'name', 'username'])
            ->orderBy('name')
            ->get();

        return view('livewire.auditoria.bitacora-auditoria', [
            'registros' => $registros,
            'modulos' => $bitacoraService->etiquetasModulos(),
            'eventos' => $bitacoraService->etiquetasEventos(),
            'usuarios' => $usuarios,
            'registroModal' => $registroModal,
            'detalleModal' => $detalleModal,
            'bitacoraService' => $bitacoraService,
        ]);
    }

    private function restablecerRangoPorDefecto(): void
    {
        $this->fechaDesde = now()->subDays(30)->format('Y-m-d');
        $this->fechaHasta = now()->format('Y-m-d');
    }
}
