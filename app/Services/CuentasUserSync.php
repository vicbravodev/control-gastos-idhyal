<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Lleva a la tabla users lo que cuentas dice de una persona. Se usa al entrar y al recibir un aviso.
 * Enlaza solo por cuentas_id. Si el correo ya es de otro usuario local, se detiene: nunca se adueña de él.
 */
class CuentasUserSync
{
    /** @param  array{cuentas_id: string, nombre: string, correo: string, activo: bool, version: int}  $person */
    public function sync(array $person): ?User
    {
        $user = User::where('cuentas_id', $person['cuentas_id'])->first();

        if ($user !== null && $person['version'] <= $user->cuentas_version) {
            return $user;
        }

        if ($user === null && ! $person['activo']) {
            return null; // nunca entró aquí y ya no tiene acceso: no hay nada que crear
        }

        $taken = User::where('email', $person['correo'])
            ->when($user, fn ($q) => $q->whereKeyNot($user->id))
            ->exists();

        if ($taken) {
            Log::error('cuentas: el correo ya es de otro usuario', ['cuentas_id' => $person['cuentas_id'], 'correo' => $person['correo']]);

            throw new RuntimeException('El correo ya es de otro usuario de este sistema.');
        }

        $user ??= new User;
        $user->forceFill([
            'cuentas_id' => $person['cuentas_id'],
            'name' => $person['nombre'],
            'email' => $person['correo'],
            'cuentas_version' => $person['version'],
            // Se conserva la fecha original de la baja; volver a tener acceso la quita.
            'deactivated_at' => $person['activo'] ? null : ($user->deactivated_at ?? now()),
        ])->save();

        return $user;
    }
}
