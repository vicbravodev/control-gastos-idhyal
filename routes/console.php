<?php

use App\Cuentas\Jobs\NotifySystem;
use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use App\Models\Role;
use App\Models\Syndicate;
use App\Models\User;
use App\Support\AppMode;
use App\Support\Informes;
use App\Support\InformesException;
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

Artisan::command('cuentas:sistema {nombre} {url : Dirección del sistema, p. ej. https://gastos.idhyal.com} {remitente : Desde dónde invita, p. ej. notificaciones@idhyal.com} {--aviso= : Dirección interna para los avisos, si no es la pública} {--sin-acceso : El rol y el alcance se dan en el propio sistema (Informes), no desde la ficha de cuentas}', function (string $nombre, string $url, string $remitente) {
    if (! AppMode::cuentas()) {
        $this->error('Solo en modo cuentas (APP_MODE=cuentas).');

        return 1;
    }

    $url = rtrim($url, '/');
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient($nombre, [$url.'/auth/cuentas/callback'], true);
    $webhookSecret = Str::random(64);
    Client::whereKey($client->id)->first()->forceFill(['webhook_secret' => $webhookSecret, 'mail_from' => $remitente, 'webhook_url' => $this->option('aviso'), 'manages_access' => ! $this->option('sin-acceso')])->save();

    $this->info("Sistema «{$nombre}» registrado. Pon esto en su Environment (no se vuelve a mostrar):");
    $this->line("CUENTAS_CLIENT_ID={$client->id}");
    $this->line("CUENTAS_CLIENT_SECRET={$client->plainSecret}");
    $this->line("CUENTAS_WEBHOOK_SECRET={$webhookSecret}");
})->purpose('Registra un sistema (gastos o Informes) que inicia sesión contra cuentas');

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

Artisan::command('cuentas:importar {archivo : xlsx o csv con columnas de nombre, apellido (opcional) y correo} {--prueba : Solo muestra lo que haría, sin guardar nada} {--omitir=* : Correos que no se importan} {--sistema= : Nombre del sistema al que entran todos, en lugar de por dominio; a quien ya existía se le agrega}', function (string $archivo) {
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

    $only = null;
    if ($this->option('sistema') !== null) {
        $only = Client::where('revoked', false)->where('name', $this->option('sistema'))->first();
        if ($only === null) {
            $this->error('No existe ese sistema. Los registrados: '.Client::where('revoked', false)->pluck('name')->join(', ').'.');

            return 1;
        }
    }

    // Sin --sistema, el sistema sale del dominio del correo: el gastos que invita desde ese mismo dominio.
    // Los que dan su propio acceso (Informes) no entran por dominio: comparten dominio con su gastos.
    $systemsByDomain = Client::where('revoked', false)->where('manages_access', true)->whereNotNull('mail_from')->get()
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

        $systems = $only ? [$only->id] : ($systemsByDomain[Str::after($email, '@')] ?? []);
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
    // Con --sistema, a quien ya existía se le agrega ese sistema (sin quitarle los que tenía).
    Account::with('systems:id')->whereIn('email', $report['ya existían'])->get()
        ->each(function (Account $a) use ($only) {
            if ($only !== null && ! $a->systems->contains($only)) {
                $a->systems()->attach($only->id);
                // Agregar un sistema no toca la fila: sin esto, el aviso llevaría la versión vieja y se ignoraría.
                $a->forceFill(['version' => $a->version + 1])->saveQuietly();
                DB::table('account_events')->insert(['account_id' => $a->id, 'action' => 'importacion', 'data' => json_encode(['sistemas' => [$only->id]]), 'created_at' => now()]);
                $a->load('systems:id');
            }
            $a->systems->each(fn (Client $c) => NotifySystem::dispatch($c->id, $a->id));
        });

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

Artisan::command('gastos:emparejar-sindicatos {--par=* : Pareja manual id_aqui:id_informes, para las ramas que no coinciden solas} {--prueba : Solo muestra lo que haría}', function () {
    if (! Informes::enabled()) {
        $this->error('Solo con informes conectado (INFORMES_URL e INFORMES_SECRET, en una marca con recibos).');

        return 1;
    }

    try {
        $remote = collect(Informes::syndicates());
    } catch (InformesException $e) {
        $this->error($e->getMessage());

        return 1;
    }

    // Cada rama de informes («Alimentos FESIL») cae en un sindicato de aquí (FESIL): a mano con --par, si ya
    // tenía pareja la conserva, si no por nombre igual o por las siglas de aquí como palabra en el nombre de allá.
    $key = fn (string $name) => Str::of($name)->ascii()->lower()->squish()->value();
    $local = Syndicate::query()->orderBy('name')->get();
    $current = DB::table('informes_syndicates')->pluck('syndicate_id', 'informes_id');
    $manual = collect($this->option('par'))->mapWithKeys(function (string $pair) {
        [$here, $there] = array_map('intval', explode(':', $pair) + [1 => 0]);

        return [$there => $here];
    });
    $guess = fn (array $r) => $local->first(fn (Syndicate $s) => $key($s->name) === $key($r['name']))
        ?? $local->first(fn (Syndicate $s) => filled($s->short_name)
            && preg_match('/\b'.preg_quote($key($s->short_name), '/').'\b/', $key($r['name'])));

    $rows = $remote->sortBy('name')->map(fn (array $r) => ['remote' => $r, 'local' => match (true) {
        $manual->has($r['id']) => $local->firstWhere('id', $manual[$r['id']]),
        $current->has($r['id']) => $local->firstWhere('id', $current[$r['id']]),
        default => $guess($r),
    }]);

    $this->table(['En informes', 'Aquí'], $rows->map(fn ($r) => [
        "{$r['remote']['id']} {$r['remote']['name']}",
        $r['local'] ? "{$r['local']->id} {$r['local']->name}" : '— sin pareja —',
    ])->all());

    if ($this->option('prueba')) {
        $this->info('Modo prueba: no se guardó nada.');

        return 0;
    }

    $paired = $rows->filter(fn ($r) => $r['local'] !== null);
    DB::transaction(function () use ($paired) {
        DB::table('informes_syndicates')->delete();
        DB::table('informes_syndicates')->insert($paired->map(fn ($r) => [
            'informes_id' => $r['remote']['id'], 'name' => $r['remote']['name'], 'syndicate_id' => $r['local']->id,
            'created_at' => now(), 'updated_at' => now(),
        ])->values()->all());
    });

    $this->info("Emparejadas: {$paired->count()} de {$rows->count()} ramas. Las empresas de una rama sin pareja no salen al hacer recibos.");
})->purpose('Empareja las ramas de informes con los sindicatos de aquí (por siglas, nombre o a mano)');
