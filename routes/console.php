<?php

use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Support\AppMode;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// --- Modo cuentas -------------------------------------------------------------

Artisan::command('cuentas:sistema {nombre} {url : Dirección del sistema, p. ej. https://gastos.idhyal.com} {remitente : Desde dónde invita, p. ej. notificaciones@idhyal.com} {--aviso= : Dirección interna para los avisos, si no es la pública}', function (string $nombre, string $url, string $remitente) {
    if (! AppMode::cuentas()) {
        $this->error('Solo en modo cuentas (APP_MODE=cuentas).');

        return 1;
    }

    $url = rtrim($url, '/');
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient($nombre, [$url.'/auth/cuentas/callback'], true);
    $webhookSecret = Str::random(64);
    Client::whereKey($client->id)->first()->forceFill(['webhook_secret' => $webhookSecret, 'mail_from' => $remitente, 'webhook_url' => $this->option('aviso')])->save();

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
    // El primer administrador entra a todos los sistemas registrados.
    $account->systems()->syncWithoutDetaching(Client::where('revoked', false)->pluck('id'));

    $this->line("cuentas_id: {$account->uuid}");
    $this->info("{$account->email} es administrador. Enlace para crear su contraseña (vence en 24 horas):");
    $this->line(route('password.reset', ['token' => Password::broker()->createToken($account), 'email' => $account->email]));
    $this->line('Al entrar se le pedirá activar el doble factor antes de usar el panel.');
})->purpose('Crea o promueve al primer administrador de cuentas');

// --- Modo gastos con cuentas ------------------------------------------------------

Artisan::command('gastos:asignar-rol {correo} {rol : slug del rol, p. ej. super_admin}', function (string $correo, string $rol) {
    $user = User::where('email', mb_strtolower(trim($correo)))->first();
    $role = Role::where('slug', $rol)->first();

    if ($user === null || $role === null) {
        $this->error($user === null ? 'No existe ese usuario aquí; primero debe entrar una vez o llegar el aviso de cuentas.' : 'No existe ese rol.');

        return 1;
    }

    $user->forceFill(['role_id' => $role->id])->save();
    Log::warning('gastos: rol asignado por consola', ['user_id' => $user->id, 'rol' => $rol]);
    $this->info("{$user->email} ahora es {$role->name}.");
})->purpose('Asigna rol a un usuario (para el primer administrador)');

Artisan::command('gastos:login-link {correo}', function (string $correo) {
    $user = User::where('email', mb_strtolower(trim($correo)))->whereNull('deactivated_at')->first();

    if ($user === null) {
        $this->error('No existe ese usuario activo.');

        return 1;
    }

    Log::warning('gastos: enlace de emergencia generado', ['user_id' => $user->id]);
    $this->info('Enlace de un solo uso, vence en 10 minutos:');
    $this->line(URL::temporarySignedRoute('cuentas.emergencia', now()->addMinutes(10), ['user' => $user->id]));
})->purpose('Enlace de entrada de emergencia (si cuentas no responde, o en local)');

Artisan::command('gastos:enlazar {correo} {uuid : el cuentas_id de la persona}', function (string $correo, string $uuid) {
    $user = User::where('email', mb_strtolower(trim($correo)))->first();

    if ($user === null || $user->cuentas_id !== null || ! Str::isUuid($uuid) || User::where('cuentas_id', $uuid)->exists()) {
        $this->error('No se enlazó: el usuario no existe aquí, ya está enlazado, o ese cuentas_id ya es de otro.');

        return 1;
    }

    $user->forceFill(['cuentas_id' => $uuid])->save();
    Log::warning('gastos: usuario enlazado a cuentas por consola', ['user_id' => $user->id, 'cuentas_id' => $uuid]);
    $this->info("{$user->email} quedó enlazado; conserva su rol y su historial.");
})->purpose('Enlaza un usuario que ya existía aquí con su persona en cuentas');
