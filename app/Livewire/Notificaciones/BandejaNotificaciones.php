<?php

namespace App\Livewire\Notificaciones;

use App\Models\User;
use App\Services\NotificacionService;
use App\Support\WindowedPaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class BandejaNotificaciones extends Component
{
    use WithPagination;

    public string $estadoFiltro = 'todas';

    public string $tipoFiltro = '';

    public ?string $mensajeExito = null;

    public ?string $mensajeError = null;

    public function updatedEstadoFiltro(): void
    {
        $this->resetPage();
    }

    public function updatedTipoFiltro(): void
    {
        $this->resetPage();
    }

    public function marcarComoLeida(string $notificationId): void
    {
        $usuario = $this->usuarioActual();
        $notificacion = $usuario->notifications()->whereKey($notificationId)->firstOrFail();
        $notificacion->markAsRead();
        $this->mensajeExito = 'Notificación marcada como leída.';
    }

    public function marcarTodasComoLeidas(): void
    {
        $usuario = $this->usuarioActual();
        $usuario->unreadNotifications()->update(['read_at' => now()]);
        $this->mensajeExito = 'Todas las notificaciones pendientes fueron marcadas como leídas.';
    }

    public function abrir(string $notificationId): mixed
    {
        $usuario = $this->usuarioActual();
        $notificacion = $usuario->notifications()->whereKey($notificationId)->firstOrFail();
        $notificacion->markAsRead();

        $url = (string) ($notificacion->data['url'] ?? '');

        return redirect()->to($url !== '' ? $url : route('dashboard'));
    }

    public function render(NotificacionService $notificacionService): View
    {
        $usuario = $this->usuarioActual();

        $query = DatabaseNotification::query()
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $usuario->id)
            ->when($this->estadoFiltro === 'pendientes', fn ($q) => $q->whereNull('read_at'))
            ->when($this->estadoFiltro === 'leidas', fn ($q) => $q->whereNotNull('read_at'))
            ->when($this->tipoFiltro !== '', fn ($q) => $q->where('data->tipo', $this->tipoFiltro))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $notificaciones = WindowedPaginator::paginate($query, (int) config('siger.paginacion.por_pagina', 12));

        $resumen = DatabaseNotification::query()
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $usuario->id)
            ->toBase()
            ->selectRaw(
                'COUNT(*) as total,
                COALESCE(SUM(CASE WHEN read_at IS NULL THEN 1 ELSE 0 END), 0) as pendientes,
                COALESCE(SUM(CASE WHEN read_at IS NOT NULL THEN 1 ELSE 0 END), 0) as leidas'
            )
            ->first();

        return view('livewire.notificaciones.bandeja-notificaciones', [
            'notificaciones' => $notificaciones,
            'tipos' => $notificacionService->tipos(),
            'resumen' => [
                'total' => (int) ($resumen->total ?? 0),
                'pendientes' => (int) ($resumen->pendientes ?? 0),
                'leidas' => (int) ($resumen->leidas ?? 0),
            ],
        ]);
    }

    private function usuarioActual(): User
    {
        /** @var User|null $usuario */
        $usuario = Auth::user();
        abort_unless($usuario !== null && $usuario->activo, 403);

        return $usuario;
    }
}
