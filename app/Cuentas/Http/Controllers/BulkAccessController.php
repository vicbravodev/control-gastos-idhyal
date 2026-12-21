<?php

namespace App\Cuentas\Http\Controllers;

use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Asigna rol, región, área y sindicatos a muchas personas en un gastos, que es donde se guardan y se validan. */
class BulkAccessController
{
    public function index(Request $request): Response
    {
        $systems = Client::query()->where('revoked', false)->whereNotNull('webhook_secret')->where('manages_access', true)->orderBy('name')->get();
        $client = $systems->firstWhere('id', $request->query('sistema')) ?? $systems->first();
        abort_if($client === null, 404);

        $error = null;
        $access = [];
        try {
            $response = $client->accessMany($request->user());
            $response->successful() ? $access = $response->json() : $error = $this->error($response->status(), $client);
        } catch (ConnectionException) {
            $error = "{$client->name} no responde; recarga en un momento.";
        }

        $there = collect($access['personas'] ?? [])->keyBy('cuentas_id');
        $people = $this->people($client)->orderBy('name')->get();

        return Inertia::render('cuentas/usuarios/accesos', [
            'sistemas' => $systems->map(fn (Client $c) => ['id' => $c->id, 'nombre' => $c->name])->values(),
            'sistema' => $client->id,
            'error' => $error,
            'catalogos' => $error === null ? collect($access)->except('personas') : null,
            'personas' => $people->filter(fn (Account $a) => $there->has($a->uuid))->map(fn (Account $a) => [
                ...collect($there[$a->uuid])->except('cuentas_id'),
                'id' => $a->id,
                'nombre' => $a->name,
                'correo' => $a->email,
            ])->values(),
            // Aún no reciben el aviso de cuentas: no hay a quién asignarle nada allá.
            'sin_llegar' => $error === null ? $people->reject(fn (Account $a) => $there->has($a->uuid))->count() : 0,
        ]);
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        abort_unless($client->manages_access && $client->webhook_secret !== null && ! $client->revoked, 404);
        $ids = $request->validate(['ids' => ['required', 'array', 'max:1000'], 'ids.*' => ['integer']])['ids'];
        $changes = $request->only(['role_id', 'region_id', 'state_id', 'department_id', 'syndicate_ids', 'reemplazar_sindicatos']);
        $people = $this->people($client)->whereKey($ids)->get()->keyBy('uuid');
        if ($people->isEmpty()) {
            return back()->withErrors(['acceso' => "Ninguna de esas personas entra a {$client->name}."]);
        }

        try {
            $response = $client->accessMany($request->user(), 'PUT', ['personas' => $people->keys()->all(), ...$changes]);
        } catch (ConnectionException) {
            return back()->withErrors(['acceso' => "{$client->name} no respondió a tiempo; recarga para ver qué quedó guardado."]);
        }

        if ($response->status() === 422) {
            return back()->withErrors(collect($response->json('errors', []))->map(fn ($m) => $m[0] ?? '')->all());
        }
        if (! $response->successful()) {
            return back()->withErrors(['acceso' => $this->error($response->status(), $client)]);
        }

        $changed = $people->toBase()->only($response->json('cambiadas', []));
        DB::table('account_events')->insert($changed->map(fn (Account $a) => [
            'actor_id' => $request->user()->id,
            'account_id' => $a->id,
            'action' => 'acceso',
            'data' => json_encode(['sistema' => $client->id, 'cambios' => $changes, 'en_bloque' => true]),
            'created_at' => now(),
        ])->values()->all());

        $rejected = collect($response->json('errores', []))
            ->map(fn (string $why, string $uuid) => "{$people[$uuid]->name}: {$why}")->values();

        $back = back();
        if ($changed->isNotEmpty()) {
            $back->with('status', "Se guardó el acceso de {$changed->count()} ".($changed->count() === 1 ? 'persona' : 'personas')." en {$client->name}.");
        }

        return $rejected->isEmpty() ? $back : $back->withErrors(['personas' => $rejected->join("\n")]);
    }

    private function people(Client $client): Builder
    {
        return Account::query()->whereNull('deactivated_at')->whereRelation('systems', 'oauth_clients.id', $client->id);
    }

    private function error(int $status, Client $client): string
    {
        return match ($status) {
            403 => "En {$client->name} tu usuario no tiene permiso de administrar usuarios.",
            404 => "{$client->name} aún no tiene la versión que permite asignar en bloque: hay que desplegarlo.",
            429 => "{$client->name} recibió demasiadas llamadas; intenta en un minuto.",
            default => "{$client->name} no pudo responder ({$status}).",
        };
    }
}
