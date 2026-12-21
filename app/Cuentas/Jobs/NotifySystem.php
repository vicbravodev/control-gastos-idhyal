<?php

namespace App\Cuentas\Jobs;

use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

/**
 * Avisa a un sistema de gastos cómo está hoy una persona: nombre, correo y si puede entrar.
 * Manda la foto completa, no el cambio, así que un aviso repetido o fuera de orden no daña nada:
 * el sistema ignora cualquiera con versión menor o igual a la que ya tiene.
 */
class NotifySystem implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;

    public function __construct(public string $clientId, public int $accountId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300, 900, 3600];
    }

    public function handle(): void
    {
        $client = Client::find($this->clientId);
        $account = Account::find($this->accountId);

        if ($client === null || $account === null || $client->webhook_secret === null) {
            return;
        }

        $body = json_encode([
            'cuentas_id' => $account->uuid,
            'nombre' => $account->name,
            'correo' => $account->email,
            'activo' => $account->canEnter($client),
            'version' => $account->version,
        ], JSON_THROW_ON_ERROR);
        $timestamp = (string) time();

        Http::withHeaders([
            'X-Cuentas-Timestamp' => $timestamp,
            'X-Cuentas-Firma' => hash_hmac('sha256', $timestamp.'.'.$body, $client->webhook_secret),
        ])
            ->withBody($body, 'application/json')
            ->timeout(10)
            ->post(rtrim($client->webhook_url ?? $client->homeUrl(), '/').'/cuentas/aviso')
            ->throw();
    }
}
