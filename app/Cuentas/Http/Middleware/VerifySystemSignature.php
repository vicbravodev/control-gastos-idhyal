<?php

namespace App\Cuentas\Http\Middleware;

use App\Cuentas\Models\Client;
use App\Support\CuentasSignature;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Llamada firmada de un sistema (gastos o informes) a cuentas, con su webhook_secret. Quien actúa es el sistema. */
class VerifySystemSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) $request->header('X-Cuentas-Actor');
        $client = Str::isUuid($id) ? Client::query()->where('revoked', false)->find($id) : null;

        abort_unless($client !== null && CuentasSignature::valid($request, (string) $client->webhook_secret), 401);

        $request->attributes->set('sistema', $client);

        return $next($request);
    }
}
