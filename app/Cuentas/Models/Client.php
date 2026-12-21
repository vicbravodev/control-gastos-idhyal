<?php

namespace App\Cuentas\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Passport\Client as PassportClient;

/** Un sistema que inicia sesión contra cuentas (gastos IDHYAL, gastos CONASIM). */
class Client extends PassportClient
{
    protected function casts(): array
    {
        return ['webhook_secret' => 'encrypted'];
    }

    /** Son sistemas propios: no se pide "¿autorizas a esta app?". */
    public function skipsAuthorization(Authenticatable $user, array $scopes): bool
    {
        return true;
    }

    /** Página de inicio del sistema, sacada de su URL de regreso. */
    public function homeUrl(): string
    {
        $uri = parse_url($this->redirect_uris[0] ?? '');

        return ($uri['scheme'] ?? 'https').'://'.($uri['host'] ?? '').(isset($uri['port']) ? ':'.$uri['port'] : '');
    }
}
