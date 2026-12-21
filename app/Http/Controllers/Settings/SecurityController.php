<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use App\Services\CuentasLogin;
use App\Support\Cuentas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

class SecurityController extends Controller implements HasMiddleware
{
    /**
     * Get the middleware that should be assigned to the controller.
     */
    public static function middleware(): array
    {
        return Features::canManageTwoFactorAuthentication()
            && Features::optionEnabled(Features::twoFactorAuthentication(), 'confirmPassword')
                ? [new Middleware('password.confirm', only: ['edit'])]
                : [];
    }

    /**
     * Show the user's security settings page.
     */
    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        // La contraseña se cambia aquí y se guarda en cuentas; el doble factor se activa allá.
        if (Cuentas::enabled()) {
            return Inertia::render('settings/security', ['twoFactorUrl' => Cuentas::url('settings/security')]);
        }

        $props = [
            'canManageTwoFactor' => Features::canManageTwoFactorAuthentication(),
        ];

        if (Features::canManageTwoFactorAuthentication()) {
            $request->ensureStateIsValid();

            $props['twoFactorEnabled'] = $request->user()->hasEnabledTwoFactorAuthentication();
            $props['requiresConfirmation'] = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        return Inertia::render('settings/security', $props);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request, CuentasLogin $cuentas): RedirectResponse
    {
        if (Cuentas::enabled()) {
            $cuentas->call('contrasena/cambio', [
                'cuentas_id' => $request->user()->cuentas_id,
                ...$request->only(['current_password', 'password', 'password_confirmation']),
            ], 'current_password');

            return back();
        }

        $request->user()->update([
            'password' => $request->password,
        ]);

        return back();
    }
}
