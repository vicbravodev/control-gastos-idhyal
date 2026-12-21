<?php

namespace App\Cuentas\Http\Controllers;

use App\Cuentas\Jobs\NotifySystem;
use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use App\Cuentas\Notifications\EmailChanged;
use App\Cuentas\Notifications\Invitation;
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

        return Inertia::render('cuentas/usuarios/index', [
            'q' => $search,
            'usuarios' => Account::query()
                ->with('systems:id,name')
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%")))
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

        $account->notify(new Invitation);
        $this->notifySystems($account, $data['sistemas']);

        return to_route('cuentas.usuarios.index')->with('status', "Se dio de alta a {$account->name} y se le mandó el correo para crear su contraseña.");
    }

    public function edit(Account $account): Response
    {
        return Inertia::render('cuentas/usuarios/form', ['usuario' => $this->present($account), 'sistemas' => $this->systems()]);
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

        $account->forceFill(['deactivated_at' => now()])->save();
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

        $account->notify(new Invitation);
        $this->log($request, $account, 'invitacion');

        return back()->with('status', "Se mandó a {$account->email} el correo para crear su contraseña.");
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
