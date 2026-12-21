<?php

use App\Cuentas\Jobs\NotifySystem;
use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Support\AppMode;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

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

Artisan::command('cuentas:importar {archivo : xlsx o csv con columnas de nombre, apellido (opcional) y correo} {--prueba : Solo muestra lo que haría, sin guardar nada} {--omitir=* : Correos que no se importan}', function (string $archivo) {
    if (! AppMode::cuentas()) {
        $this->error('Solo en modo cuentas (APP_MODE=cuentas).');

        return 1;
    }

    if (! is_file($archivo)) {
        $this->error("No existe el archivo {$archivo}.");

        return 1;
    }

    $reader = str_ends_with(strtolower($archivo), '.csv') ? new CsvReader : new XlsxReader;
    $reader->open($archivo);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_map(fn ($v) => trim((string) $v), $row->toArray());
        }
        break; // solo la primera hoja
    }
    $reader->close();

    $header = array_map(mb_strtolower(...), array_shift($rows) ?? []);
    $column = fn (string ...$names) => collect($header)->search(fn (string $h) => Str::contains($h, $names));
    [$firstCol, $lastCol, $emailCol] = [$column('first name', 'nombre'), $column('last name', 'apellido'), $column('email', 'correo')];

    if ($firstCol === false || $emailCol === false) {
        $this->error('El archivo necesita columnas de nombre y correo (p. ej. «First Name» y «Email Address»).');

        return 1;
    }

    // El sistema sale del dominio del correo: el que invita desde ese mismo dominio.
    $systemsByDomain = Client::where('revoked', false)->whereNotNull('mail_from')->get()
        ->groupBy(fn (Client $c) => Str::after($c->mail_from, '@'))
        ->map(fn ($clients) => $clients->pluck('id')->all());
    // Buzón compartido: su «persona» se llama como la empresa (Cobranza Idhyal, Facturacion IDHYAL).
    $companies = array_keys(config('brand.brands'));
    $skip = array_map(fn ($e) => mb_strtolower(trim($e)), $this->option('omitir'));
    $existing = Account::pluck('email')->flip();

    $report = ['nuevas' => [], 'sin sistema' => [], 'ya existían' => [], 'repetidas en el archivo' => [], 'correo inválido' => [], 'buzón compartido u omitida' => []];
    $seen = [];
    $new = [];

    foreach ($rows as $row) {
        $email = mb_strtolower($row[$emailCol] ?? '');
        $first = $row[$firstCol] ?? '';
        $last = $lastCol === false ? '' : ($row[$lastCol] ?? '');
        $name = trim("{$first} {$last}");
        if ($email === '' && $name === '') {
            continue;
        }
        if ($name === mb_strtoupper($name)) {
            $name = mb_convert_case(mb_strtolower($name), MB_CASE_TITLE);
        }

        $group = match (true) {
            filter_var($email, FILTER_VALIDATE_EMAIL) === false || $name === '' => 'correo inválido',
            isset($seen[$email]) => 'repetidas en el archivo',
            $existing->has($email) => 'ya existían',
            in_array($email, $skip, true), in_array(mb_strtolower($last), $companies, true), in_array(mb_strtolower($first), $companies, true) => 'buzón compartido u omitida',
            default => null,
        };
        $seen[$email] = true;

        if ($group !== null) {
            $report[$group][] = $email ?: $name;

            continue;
        }

        $systems = $systemsByDomain[Str::after($email, '@')] ?? [];
        $report[$systems === [] ? 'sin sistema' : 'nuevas'][] = $email;
        $new[] = compact('name', 'email', 'systems');
    }

    $this->table(['', 'Personas'], collect($report)->map(fn ($emails, $group) => [$group, count($emails)])->values()->all());
    foreach (['sin sistema', 'repetidas en el archivo', 'correo inválido', 'buzón compartido u omitida'] as $group) {
        if ($report[$group] !== []) {
            $this->line("<comment>{$group}:</comment> ".implode(', ', $report[$group]));
        }
    }
    $perSystem = collect($new)->flatMap(fn ($p) => $p['systems'])->countBy()
        ->map(fn ($n, $id) => Client::find($id)->name.": {$n}")->join(', ');
    $this->line('Por sistema: '.($perSystem ?: 'ninguno'));

    if ($this->option('prueba')) {
        $this->info('Modo prueba: no se guardó nada.');

        return 0;
    }

    // Volver a correrlo repite el aviso a los que ya existían: si alguno falló, así se arregla. Sin cambios, el gastos lo ignora.
    Account::with('systems:id')->whereIn('email', $report['ya existían'])->get()
        ->each(fn (Account $a) => $a->systems->each(fn (Client $c) => NotifySystem::dispatch($c->id, $a->id)));

    DB::transaction(function () use ($new) {
        foreach ($new as $person) {
            $account = Account::create(['name' => $person['name'], 'email' => $person['email']]);
            $account->systems()->sync($person['systems']);
            DB::table('account_events')->insert([
                'account_id' => $account->id,
                'action' => 'importacion',
                'data' => json_encode(['sistemas' => $person['systems']]),
                'created_at' => now(),
            ]);
            // Cada gastos crea a la persona sin rol: se le puede asignar antes de que entre.
            foreach ($person['systems'] as $clientId) {
                NotifySystem::dispatch($clientId, $account->id)->afterCommit();
            }
        }
    });

    $this->info('Se importaron '.count($new).' personas. No se mandó ningún correo: las invitaciones salen desde el panel de usuarios.');
})->purpose('Importa personas desde un xlsx o csv sin mandarles correo');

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
