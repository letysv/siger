<?php

namespace App\Policies;

use App\Models\RegistroBitacora;
use App\Models\User;

class RegistroBitacoraPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->activo && $user->hasAnyRole(['Super usuario', 'Administrador']);
    }

    public function view(User $user, RegistroBitacora $registro): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, RegistroBitacora $registro): bool
    {
        return false;
    }

    public function delete(User $user, RegistroBitacora $registro): bool
    {
        return false;
    }
}
