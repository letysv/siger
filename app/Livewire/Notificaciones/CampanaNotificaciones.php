<?php

namespace App\Livewire\Notificaciones;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class CampanaNotificaciones extends Component
{
    public function marcarComoLeida(string $notificationId): void
    {
        /** @var User|null $usuario */
        $usuario = Auth::user();
        if ($usuario === null) {
            return;
        }

        $notificacion = $usuario->notifications()->whereKey($notificationId)->first();
        $notificacion?->markAsRead();
    }

    public function abrir(string $notificationId): mixed
    {
        /** @var User|null $usuario */
        $usuario = Auth::user();
        abort_unless($usuario !== null, 403);

        $notificacion = $usuario->notifications()->whereKey($notificationId)->firstOrFail();
        $notificacion->markAsRead();

        $url = (string) ($notificacion->data['url'] ?? '');

        return redirect()->to($url !== '' ? $url : route('notificaciones.index'));
    }

    public function render(): View
    {
        /** @var User|null $usuario */
        $usuario = Auth::user();

        $pendientesCount = $usuario !== null ? $usuario->unreadNotifications()->count() : 0;
        $recientes = $usuario !== null
            ? $usuario->unreadNotifications()->latest()->limit(5)->get()
            : collect();

        return view('livewire.notificaciones.campana-notificaciones', [
            'pendientesCount' => $pendientesCount,
            'recientes' => $recientes,
        ]);
    }
}
