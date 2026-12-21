<?php

namespace App\Cuentas\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** El panel de usuarios es solo para administradores activos y con doble factor. */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->user();

        abort_unless($account?->is_admin && $account->isActive(), 403);

        if ($account->two_factor_confirmed_at === null) {
            return redirect('/settings/security')
                ->with('status', 'Activa el doble factor para administrar usuarios.');
        }

        return $next($request);
    }
}
