<?php

namespace App\Cuentas\Http;

use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * Después de entrar, la persona casi siempre vuelve a /oauth/authorize, que la manda al gastos de otro
 * dominio. El formulario de Inertia va por XHR y el navegador bloquea ese salto (CORS), así que se pide
 * una visita de página completa.
 */
class FullPageLoginResponse implements LoginResponse, TwoFactorLoginResponse
{
    /** @param  Request  $request */
    public function toResponse($request): Response
    {
        $url = redirect()->intended(Fortify::redirects('login'))->getTargetUrl();

        return $request->header('X-Inertia')
            ? response('', 409, ['X-Inertia-Location' => $url])
            : redirect()->to($url);
    }
}
