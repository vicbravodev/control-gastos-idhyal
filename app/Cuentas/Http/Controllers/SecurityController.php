<?php

namespace App\Cuentas\Http\Controllers;

use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use Inertia\Inertia;
use Inertia\Response;

/** Contraseña y doble factor: se cambian una vez aquí y valen para todos los sistemas. */
class SecurityController
{
    public function __invoke(TwoFactorAuthenticationRequest $request): Response
    {
        $request->ensureStateIsValid();

        return Inertia::render('cuentas/seguridad', [
            'twoFactorEnabled' => $request->user()->hasEnabledTwoFactorAuthentication(),
        ]);
    }
}
