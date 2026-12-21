<?php

use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use App\Support\AppMode;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// --- Modo cuentas -------------------------------------------------------------

Artisan::command('cuentas:sistema {nombre} {url : Dirección del sistema, p. ej. https://gastos.idhyal.com}', function (string $nombre, string $url) {
    if (! AppMode::cuentas()) {
        $this->error('Solo en modo cuentas (APP_MODE=cuentas).');

        return 1;
    }

    $url = rtrim($url, '/');
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient($nombre, [$url.'/auth/cuentas/callback'], true);
    $webhookSecret = Str::random(64);
    Client::whereKey($client->id)->first()->forceFill(['webhook_secret' => $webhookSecret])->save();

    $this->info("Sistema «{$nombre}» registrado. Pon esto en el Environment de ese gastos (no se vuelve a mostrar):");
    $this->line("CUENTAS_CLIENT_ID={$client->id}");
    $this->line("CUENTAS_CLIENT_SECRET={$client->plainSecret}");
    $this->line("CUENTAS_WEBHOOK_SECRET={$webhookSecret}");
})->purpose('Registra un sistema de gastos que inicia sesión contra cuentas');

Artisan::command('cuentas:admin {correo} {nombre}', function (string $correo, string $nombre) {
    if (! AppMode::cuentas()) {
        $this->error('Solo en modo cuentas (APP_MODE=cuentas).');

        return 1;
    }

    $account = Account::firstOrCreate(['email' => mb_strtolower(trim($correo))], ['name' => $nombre]);
    $account->forceFill(['is_admin' => true, 'deactivated_at' => null])->save();

    $this->info("{$account->email} es administrador. Enlace para crear su contraseña (vence en 24 horas):");
    $this->line(route('password.reset', ['token' => Password::broker()->createToken($account), 'email' => $account->email]));
    $this->line('Al entrar se le pedirá activar el doble factor antes de usar el panel.');
})->purpose('Crea o promueve al primer administrador de cuentas');
