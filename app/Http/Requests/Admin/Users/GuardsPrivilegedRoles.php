<?php

namespace App\Http\Requests\Admin\Users;

use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\Validator;

/**
 * Solo quien tiene acceso total puede dar ese acceso o editar a quien lo tiene,
 * y nadie cambia su propio rol desde el panel.
 */
trait GuardsPrivilegedRoles
{
    protected function guardPrivilegedRoles(Validator $validator, ?User $target): void
    {
        $actor = $this->user();
        if ($actor === null) {
            return;
        }

        $roleId = $this->filled('role_id') ? (int) $this->input('role_id') : null;

        if ($target !== null && $actor->id === $target->id && $roleId !== $target->role_id) {
            $validator->errors()->add('role_id', __('No puede cambiar su propio rol desde este panel.'));

            return;
        }

        if ($actor->hasPermission(User::PERMISSION_BYPASS_ALL)) {
            return;
        }

        if ($target !== null && $target->hasPermission(User::PERMISSION_BYPASS_ALL)) {
            $validator->errors()->add('role_id', __('No tiene permiso para editar a este usuario.'));

            return;
        }

        if ($roleId !== null && Role::query()->whereKey($roleId)
            ->whereHas('permissions', fn ($q) => $q->where('slug', User::PERMISSION_BYPASS_ALL))
            ->exists()) {
            $validator->errors()->add('role_id', __('No tiene permiso para asignar este rol.'));
        }
    }
}
