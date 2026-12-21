<?php

namespace App\Http\Responses;

use App\Support\Cuentas;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LogoutResponse;
use Symfony\Component\HttpFoundation\Response;

/** Salir de gastos también cierra cuentas; cuentas regresa a la página de inicio de este sistema. */
class CuentasLogoutResponse implements LogoutResponse
{
    /** @param  Request  $request */
    public function toResponse($request): Response
    {
        $url = Cuentas::url('salir').'?client_id='.config('services.cuentas.client_id');

        return $request->header('X-Inertia')
            ? response('', 409, ['X-Inertia-Location' => $url])
            : redirect()->away($url);
    }
}
