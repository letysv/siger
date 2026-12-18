<?php

namespace App\Policies;

use App\Models\RegistroBitacora;
use App\Models\User;
use App\Policies\Concerns\ChecksHelpDeskAccess;

class RegistroBitacoraPolicy
{
    use ChecksHelpDeskAccess;

    public function viewAny(User $user): bool
    {
        return $this->permits($user, 'auditoria.ver') && $this->generalAccess($user);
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
