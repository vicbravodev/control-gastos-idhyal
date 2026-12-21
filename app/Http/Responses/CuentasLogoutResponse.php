<?php

namespace App\Http\Responses;

use App\Support\Cuentas;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LogoutResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Quien entró en este dominio sale aquí mismo. Quien llegó desde cuentas también cierra allá (si no, en un
 * equipo compartido el siguiente entraría con su sesión) y cuentas lo regresa a este sistema.
 */
class CuentasLogoutResponse implements LogoutResponse
{
    /** @param  Request  $request */
    public function toResponse($request): Response
    {
        // La sesión ya se borró: el dato lo dejó CuentasServiceProvider al cerrar.
        if ($request->attributes->get('cuentas.via') !== true) {
            return redirect()->route('login');
        }

        $url = Cuentas::url('salir').'?client_id='.config('services.cuentas.client_id');

        return $request->header('X-Inertia')
            ? response('', 409, ['X-Inertia-Location' => $url])
            : redirect()->away($url);
    }
}
