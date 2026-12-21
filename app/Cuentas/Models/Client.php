<?php

namespace App\Cuentas\Models;

use App\Support\CuentasSignature;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\Client as PassportClient;

/** Un sistema que inicia sesión contra cuentas (gastos IDHYAL, gastos CONASIM). */
class Client extends PassportClient
{
    protected function casts(): array
    {
        return ['webhook_secret' => 'encrypted', 'manages_access' => 'boolean'];
    }

    /** Son sistemas propios: no se pide "¿autorizas a esta app?". */
    public function skipsAuthorization(Authenticatable $user, array $scopes): bool
    {
        return true;
    }

    /** Página de inicio del sistema, sacada de su URL de regreso. */
    /**
     * Lee (GET) o cambia (PUT) el rol, la región, el área y los sindicatos de una persona en este gastos.
     * Firmado en nombre de quien actúa: el gastos aplica los permisos que esa persona tiene allá.
     */
    public function access(Account $actor, Account $person, string $method = 'GET', array $data = []): Response
    {
        $url = rtrim($this->webhook_url ?? $this->homeUrl(), '/').'/cuentas/acceso/'.$person->uuid;
        $body = $method === 'GET' ? '' : json_encode($data, JSON_THROW_ON_ERROR);
        $http = Http::withHeaders(CuentasSignature::headers((string) $this->webhook_secret, $method, $url, $actor->uuid, $body))
            ->acceptJson()
            ->timeout(5);

        return $method === 'GET' ? $http->get($url) : $http->withBody($body, 'application/json')->send($method, $url);
    }

    /** Marca de config/brand.php del sistema: por su nombre o, si no (Informes CONASIM), por el dominio desde el que invita. */
    public function brandKey(): ?string
    {
        $from = strtolower((string) $this->mail_from);

        return collect(config('brand.brands'))->keys()->first(
            fn (string $key) => strcasecmp(config("brand.brands.{$key}.name"), $this->name) === 0
        ) ?? collect(config('brand.brands'))->keys()->first(fn (string $key) => str_contains(Str::after($from, '@'), $key));
    }

    public function homeUrl(): string
    {
        $uri = parse_url($this->redirect_uris[0] ?? '');

        return ($uri['scheme'] ?? 'https').'://'.($uri['host'] ?? '').(isset($uri['port']) ? ':'.$uri['port'] : '');
    }
}
