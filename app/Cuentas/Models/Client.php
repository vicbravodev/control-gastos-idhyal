<?php

namespace App\Cuentas\Models;

use App\Support\CuentasSignature;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Client\Response;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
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

    /**
     * Lee (GET) o cambia (PUT) el rol, la región, el área y los sindicatos de una persona en este gastos.
     * Firmado en nombre de quien actúa: el gastos aplica los permisos que esa persona tiene allá.
     */
    public function access(Account $actor, Account $person, string $method = 'GET', array $data = []): Response
    {
        return $this->signed($actor, $method, '/cuentas/acceso/'.$person->uuid, $data);
    }

    /** Lo mismo para muchas: GET trae a todas las personas del gastos con su acceso; PUT aplica un cambio a varias. */
    public function accessMany(Account $actor, string $method = 'GET', array $data = []): Response
    {
        return $this->signed($actor, $method, '/cuentas/accesos', $data, timeout: 30);
    }

    private function signed(Account $actor, string $method, string $path, array $data, int $timeout = 5): Response
    {
        $url = rtrim($this->webhook_url ?? $this->homeUrl(), '/').$path;
        $body = $method === 'GET' ? '' : json_encode($data, JSON_THROW_ON_ERROR);
        $http = Http::withHeaders(CuentasSignature::headers((string) $this->webhook_secret, $method, $url, $actor->uuid, $body))
            ->acceptJson()
            ->timeout($timeout);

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

    /** Entrar al sistema con la sesión de cuentas, sin volver a escribir la contraseña allá. */
    public function entryUrl(): string
    {
        return $this->homeUrl().'/auth/cuentas/redirect';
    }

    /** Enlace para crear la contraseña en el dominio del sistema. */
    public function passwordUrl(Account $account): string
    {
        return $this->homeUrl().'/reset-password/'.Password::broker()->createToken($account).'?'.http_build_query(['email' => $account->email]);
    }

    /** Remitente, logo y colores del sistema; los colores vuelven a los de siempre al enviarse (CuentasServiceProvider). */
    public function brandMail(MailMessage $mail): MailMessage
    {
        $key = $this->brandKey();
        if ($key !== null) {
            config(['brand.key' => $key]);
        }

        return $this->mail_from !== null ? $mail->from($this->mail_from, $this->name) : $mail;
    }

    /** Página de inicio del sistema, sacada de su URL de regreso. */
    public function homeUrl(): string
    {
        $uri = parse_url($this->redirect_uris[0] ?? '');

        return ($uri['scheme'] ?? 'https').'://'.($uri['host'] ?? '').(isset($uri['port']) ? ':'.$uri['port'] : '');
    }
}
