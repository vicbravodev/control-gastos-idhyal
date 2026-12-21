<?php

namespace App\Http\Middleware;

use App\Support\Cuentas;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Con cuentas encendido:
 * - la sesión dura como máximo 10 horas aunque se use; luego se pasa otra vez por cuentas, que decide si aún hay acceso;
 * - quien entró pero aún no tiene rol aquí solo ve «acceso pendiente».
 */
class EnsureCuentasSession
{
    public const MAX_HOURS = 10;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! Cuentas::enabled() || $user === null || $request->routeIs('logout')) {
            return $next($request);
        }

        $signedInAt = (int) $request->session()->get('cuentas.signed_in_at', 0);
        if ($signedInAt < now()->subHours(self::MAX_HOURS)->timestamp) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        if ($user->role_id === null) {
            return Inertia::render('auth/acceso-pendiente')->toResponse($request)->setStatusCode(403);
        }

        return $next($request);
    }
}
