<?php

namespace App\Cuentas\Http\Controllers;

use App\Cuentas\Jobs\NotifySystem;
use App\Cuentas\Jobs\SendInvitations;
use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use App\Cuentas\Notifications\EmailChanged;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Panel de usuarios: altas, cambios, a qué sistema entra cada quien y bajas. */
class AccountController
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q'));
        $estado = (string) $request->query('estado');
        $sistema = (string) $request->query('sistema');

        return Inertia::render('cuentas/usuarios/index', [
            'q' => $search,
            'estado' => $estado,
            'sistema' => $sistema,
            'sistemas' => $this->systems(),
            'sin_invitar' => $this->uninvited($sistema)->count(),
            'sin_sistema' => $this->withoutSystem()->count(),
            'por_sistema' => collect($this->systems())->map(fn (array $s) => [...$s, 'sin_invitar' => $this->uninvited($s['id'])->count()])->all(),
            // Los que entran a más de un sistema cuentan en cada uno: el total del aviso es de personas.
            'en_varios' => $this->uninvited('')->has('systems', '>', 1)->count(),
            'cola' => $this->queueStatus(),
            // Cuántos hay en cada estado con la búsqueda y el sistema de ahora, para las fichas del filtro.
            'conteos' => collect(['', 'sin_invitar', 'en_cola', 'sin_sistema', 'invitado', 'activo', 'baja'])
                ->mapWithKeys(fn (string $e) => [$e === '' ? 'todos' : $e => $this->filtered($search, $sistema, $e)->count()]),
            'usuarios' => $this->filtered($search, $sistema, $estado)
                ->with('systems:id,name')
                ->orderByRaw('deactivated_at is not null')
                ->orderBy('name')
                ->paginate(50)
                ->withQueryString()
                ->through(fn (Account $a) => $this->present($a)),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('cuentas/usuarios/form', ['usuario' => null, 'sistemas' => $this->systems()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $account = DB::transaction(function () use ($data, $request) {
            $account = Account::create(['name' => $data['name'], 'email' => $data['email'], 'is_admin' => $data['is_admin']]);
            $account->systems()->sync($data['sistemas']);
            $this->log($request, $account, 'alta', ['sistemas' => $data['sistemas'], 'is_admin' => $data['is_admin']]);

            return $account;
        });

        $account->invite();
        $this->notifySystems($account, $data['sistemas']);

        return to_route('cuentas.usuarios.index')->with('status', "Se dio de alta a {$account->name} y se le mandó el correo para crear su contraseña.");
    }

    public function edit(Request $request, Account $account): Response
    {
        return Inertia::render('cuentas/usuarios/form', [
            'usuario' => $this->present($account),
            'sistemas' => $this->systems(),
            // ponytail: una llamada por sistema, en serie (son dos); Http::pool si llegan a ser más.
            'accesos' => $account->systems()->whereNotNull('webhook_secret')->orderBy('name')->get()
                ->map(fn (Client $client) => [
                    'sistema' => ['id' => $client->id, 'nombre' => $client->name],
                    // Informes da su propio rol y alcance: aquí solo el enlace.
                    ...($client->manages_access
                        ? [...$this->readAccess($client, $request->user(), $account), 'enlace' => null]
                        : ['datos' => null, 'error' => null, 'enlace' => $client->entryUrl()]),
                ])
                ->values(),
        ]);
    }

    /** Guarda en un gastos el rol, la región, el área y los sindicatos; el gastos valida con los permisos de quien actúa. */
    public function updateAccess(Request $request, Account $account, Client $client): RedirectResponse
    {
        abort_unless($client->manages_access && $account->systems()->whereKey($client->id)->exists(), 404);
        $bag = $request->header('X-Inertia-Error-Bag', 'default');
        $data = $request->only(['role_id', 'region_id', 'state_id', 'department_id', 'syndicate_ids']);

        try {
            $response = $client->access($request->user(), $account, 'PUT', $data);
        } catch (ConnectionException) {
            return back()->withErrors(['acceso' => "{$client->name} no responde; intenta en un momento."], $bag);
        }

        if ($response->status() === 422) {
            return back()->withErrors(collect($response->json('errors', []))->map(fn ($m) => $m[0] ?? '')->all(), $bag);
        }
        if (! $response->successful()) {
            return back()->withErrors(['acceso' => $this->accessError($response->status(), $client)], $bag);
        }

        $this->log($request, $account, 'acceso', ['sistema' => $client->id, 'cambios' => $data]);

        return back()->with('status', "Se guardó el acceso de {$account->name} en {$client->name}.");
    }

    /** @return array{datos: mixed, error: ?string} */
    private function readAccess(Client $client, Account $actor, Account $person): array
    {
        try {
            $response = $client->access($actor, $person);
        } catch (ConnectionException) {
            return ['datos' => null, 'error' => "{$client->name} no responde; recarga en un momento."];
        }

        return $response->successful()
            ? ['datos' => $response->json(), 'error' => null]
            : ['datos' => null, 'error' => $this->accessError($response->status(), $client)];
    }

    private function accessError(int $status, Client $client): string
    {
        return match ($status) {
            404 => "Aún no llega a {$client->name}. Recarga en un momento.",
            403 => "En {$client->name} tu usuario no tiene permiso de administrar usuarios.",
            default => "{$client->name} no pudo responder ({$status}).",
        };
    }

    public function update(Request $request, Account $account): RedirectResponse
    {
        $data = $this->validated($request, $account);
        $isSelf = $request->user()->is($account);

        if ($isSelf && ! $data['is_admin']) {
            return back()->withErrors(['is_admin' => 'No puedes quitarte a ti mismo el permiso de administrar.']);
        }

        $before = $account->systems()->pluck('oauth_clients.id')->all();
        $oldEmail = $account->email;

        DB::transaction(function () use ($account, $data, $request, $before, $oldEmail) {
            $account->update(['name' => $data['name'], 'email' => $data['email'], 'is_admin' => $data['is_admin']]);
            $changes = $account->systems()->sync($data['sistemas']);
            if (array_filter($changes) !== [] && ! $account->wasChanged()) {
                // Cambiar solo los sistemas no toca la fila: sin esto, el aviso llevaría la versión vieja y se ignoraría.
                $account->forceFill(['version' => $account->version + 1])->saveQuietly();
            }
            $this->log($request, $account, 'cambio', [
                'correo' => $oldEmail !== $account->email ? [$oldEmail, $account->email] : null,
                'sistemas' => [$before, $data['sistemas']],
                'is_admin' => $data['is_admin'],
            ]);
        });

        // Quitar un sistema corta lo que ya tenía abierto con él.
        $removed = array_diff($before, $data['sistemas']);
        if ($removed !== []) {
            $account->tokens()->whereIn('client_id', $removed)->update(['revoked' => true]);
        }

        if ($oldEmail !== $account->email) {
            Notification::route('mail', $oldEmail)->notify(new EmailChanged($account->email));
        }

        $this->notifySystems($account, array_unique([...$before, ...$data['sistemas']]));

        return to_route('cuentas.usuarios.index')->with('status', "Se guardaron los cambios de {$account->name}.");
    }

    /** Baja total: no entra a ningún sistema. Su historial se queda en cada uno, marcado como dado de baja. */
    public function deactivate(Request $request, Account $account): RedirectResponse
    {
        if ($request->user()->is($account)) {
            return back()->withErrors(['baja' => 'No puedes darte de baja a ti mismo.']);
        }

        $account->forceFill(['deactivated_at' => now(), 'invitation_queued_at' => null])->save();
        $account->tokens()->update(['revoked' => true]);
        DB::table('sessions')->where('user_id', $account->id)->delete();
        $this->log($request, $account, 'baja');
        $this->notifySystems($account, $account->systems()->pluck('oauth_clients.id')->all());

        return back()->with('status', "{$account->name} quedó dado de baja.");
    }

    public function reactivate(Request $request, Account $account): RedirectResponse
    {
        $account->forceFill(['deactivated_at' => null])->save();
        $this->log($request, $account, 'reactivacion');
        $this->notifySystems($account, $account->systems()->pluck('oauth_clients.id')->all());

        return back()->with('status', "{$account->name} puede volver a entrar.");
    }

    public function invite(Request $request, Account $account): RedirectResponse
    {
        abort_unless($account->isActive(), 422);

        $account->invite();
        $this->log($request, $account, 'invitacion');

        return back()->with('status', "Se mandó a {$account->email} el correo para crear su contraseña.");
    }

    /**
     * Invitaciones en bloque: pone en cola a los seleccionados (aunque ya se les haya mandado, para reenviar) o, con
     * «todos», a quienes aún no reciben ninguna, de un sistema o de todos. Nunca a quien ya tiene contraseña,
     * está dado de baja o no entra a ningún sistema.
     */
    public function inviteMany(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'todos' => ['boolean'],
            'ids' => [Rule::requiredIf(! $request->boolean('todos')), 'array'],
            'ids.*' => ['integer'],
            'sistema' => ['nullable', 'uuid'],
        ]);

        $accounts = $request->boolean('todos')
            ? $this->uninvited((string) ($data['sistema'] ?? ''))->get()
            : Account::query()->invitable()->whereNull('invitation_queued_at')->whereKey($data['ids'])->get();

        DB::transaction(function () use ($accounts, $request) {
            foreach ($accounts as $account) {
                $account->forceFill(['invitation_queued_at' => now(), 'invitation_attempts' => 0, 'invitation_error' => null])->saveQuietly();
                $this->log($request, $account, 'invitacion');
            }
        });

        if ($accounts->isNotEmpty()) {
            SendInvitations::dispatch();
        }

        return back()->with('status', $accounts->count() === 1
            ? '1 invitación en cola: sale en un momento.'
            : "{$accounts->count()} invitaciones en cola: salen poco a poco.");
    }

    /** Saca de la cola a quienes faltan. Las que ya salieron, ya salieron. */
    public function stopInvitations(Request $request): RedirectResponse
    {
        $accounts = Account::query()->invitationQueue()->get();

        DB::transaction(function () use ($accounts, $request) {
            foreach ($accounts as $account) {
                $account->forceFill(['invitation_queued_at' => null, 'invitation_attempts' => 0, 'invitation_error' => null])->saveQuietly();
                $this->log($request, $account, 'invitacion_detenida');
            }
        });

        return back()->with('status', "Se detuvo el envío: {$accounts->count()} ".($accounts->count() === 1 ? 'invitación no salió.' : 'invitaciones no salieron.'));
    }

    /** @return array{pendientes: int, por_dia: int, caben_hoy: ?int, pausa_hasta: ?string} */
    private function queueStatus(): array
    {
        return [
            'pendientes' => Account::query()->invitationQueue()->count(),
            'por_dia' => (int) config('services.invitaciones.por_dia'),
            'caben_hoy' => SendInvitations::remainingToday(),
            'pausa_hasta' => SendInvitations::pausedUntil()?->toIso8601String(),
        ];
    }

    private function filtered(string $search, string $sistema, string $estado): Builder
    {
        return Account::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('email', "%{$search}%")))
            ->when($sistema !== '', fn ($q) => $q->whereRelation('systems', 'oauth_clients.id', $sistema))
            // Igual que el aviso: solo a quien ya se puede invitar. Quien no tiene sistema va en "sin_sistema".
            ->when($estado === 'sin_invitar', fn ($q) => $q->invitable()->whereNull('invited_at')->whereNull('invitation_queued_at'))
            ->when($estado === 'en_cola', fn ($q) => $q->invitable()->whereNotNull('invitation_queued_at'))
            ->when($estado === 'sin_sistema', fn ($q) => $q->whereNull('deactivated_at')->whereNull('password')->doesntHave('systems'))
            ->when($estado === 'invitado', fn ($q) => $q->whereNull('deactivated_at')->whereNull('password')->whereNotNull('invited_at')->whereNull('invitation_queued_at'))
            ->when($estado === 'activo', fn ($q) => $q->whereNull('deactivated_at')->whereNotNull('password'))
            ->when($estado === 'baja', fn ($q) => $q->whereNotNull('deactivated_at'));
    }

    private function withoutSystem(): Builder
    {
        return Account::query()->whereNull('deactivated_at')->whereNull('password')->doesntHave('systems');
    }

    private function uninvited(string $sistema): Builder
    {
        return Account::query()->invitable()
            ->whereNull('invited_at')
            ->whereNull('invitation_queued_at')
            ->when($sistema !== '', fn ($q) => $q->whereRelation('systems', 'oauth_clients.id', $sistema));
    }

    /** @return array{name: string, email: string, is_admin: bool, sistemas: list<string>} */
    private function validated(Request $request, ?Account $account = null): array
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('accounts', 'email')->ignore($account)],
            'is_admin' => ['boolean'],
            'sistemas' => ['array'],
            'sistemas.*' => ['bail', 'uuid', Rule::exists('oauth_clients', 'id')->where(fn ($q) => $q->where('revoked', false))],
        ]);

        return [
            'name' => $data['name'],
            'email' => $data['email'],
            'is_admin' => (bool) ($data['is_admin'] ?? false),
            'sistemas' => array_values(array_unique($data['sistemas'] ?? [])),
        ];
    }

    /** @param  list<string>  $clientIds */
    private function notifySystems(Account $account, array $clientIds): void
    {
        foreach ($clientIds as $clientId) {
            NotifySystem::dispatch($clientId, $account->id)->afterCommit();
        }
    }

    private function log(Request $request, Account $account, string $action, ?array $data = null): void
    {
        DB::table('account_events')->insert([
            'actor_id' => $request->user()->id,
            'account_id' => $account->id,
            'action' => $action,
            'data' => $data === null ? null : json_encode($data),
            'created_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(Account $account): array
    {
        return [
            'id' => $account->id,
            'nombre' => $account->name,
            'correo' => $account->email,
            'is_admin' => $account->is_admin,
            'activo' => $account->isActive(),
            'tiene_contrasena' => $account->password !== null,
            'invitado' => $account->invited_at !== null,
            'en_cola' => $account->invitation_queued_at !== null,
            'invitacion_error' => $account->invitation_error,
            'invitado_el' => $account->invited_at?->toIso8601String(),
            'sistemas' => $account->systems->pluck('id'),
            'sistemas_nombres' => $account->systems->pluck('name'),
        ];
    }

    /** @return list<array{id: string, nombre: string}> */
    private function systems(): array
    {
        return Client::query()->where('revoked', false)->whereNotNull('webhook_secret')->orderBy('name')
            ->get()->map(fn (Client $c) => ['id' => $c->id, 'nombre' => $c->name])->all();
    }
}
