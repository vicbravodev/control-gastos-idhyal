<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\CuentasSignature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Llamada firmada de cuentas en nombre de un administrador. Quien actúa es su usuario de aquí:
 * cuentas no da permisos, se aplican los que esa persona ya tiene en este gastos.
 */
class VerifyCuentasSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(CuentasSignature::valid($request, (string) config('services.cuentas.webhook_secret')), 401);

        $actor = User::query()
            ->whereNull('deactivated_at')
            ->where('cuentas_id', (string) $request->header('X-Cuentas-Actor'))
            ->first();
        abort_if($actor === null, 403, 'No tienes usuario activo en este sistema.');

        $request->setUserResolver(fn () => $actor);

        return $next($request);
    }
}
