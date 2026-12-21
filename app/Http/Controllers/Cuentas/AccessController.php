<?php

namespace App\Http\Controllers\Cuentas;

use App\Http\Requests\Cuentas\UpdateAccessRequest;
use App\Http\Requests\Cuentas\UpdateManyAccessRequest;
use App\Models\Department;
use App\Models\Region;
use App\Models\Role;
use App\Models\State;
use App\Models\Syndicate;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/** Cuentas lee y cambia aquí el rol, la región, el área y los sindicatos de una persona. Todo sigue viviendo aquí. */
class AccessController
{
    public function show(Request $request, User $user): JsonResponse
    {
        Gate::forUser($request->user())->authorize('manageStaffDirectory', User::class);

        return response()->json($this->present($user));
    }

    public function update(UpdateAccessRequest $request, User $user): JsonResponse
    {
        $before = $this->current($user);

        $user->forceFill(collect(UpdateAccessRequest::FIELDS)
            ->mapWithKeys(fn (string $field) => [$field => $request->filled($field) ? $request->integer($field) : null])
            ->all())->save();

        if (Brand::module('syndicates') && $request->has('syndicate_ids')) {
            $user->syndicates()->sync($request->array('syndicate_ids'));
        }

        Log::info('cuentas: acceso cambiado', [
            'actor_id' => $request->user()->id,
            'user_id' => $user->id,
            'antes' => $before,
            'despues' => $this->current($user),
        ]);

        return response()->json($this->present($user));
    }

    /** Todas las personas activas con su acceso, para asignarlo en bloque desde cuentas. */
    public function index(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('manageStaffDirectory', User::class);
        $syndicates = Brand::module('syndicates');

        return response()->json([
            'personas' => User::query()->whereNotNull('cuentas_id')->whereNull('deactivated_at')
                ->when($syndicates, fn ($q) => $q->with('syndicates:id'))
                ->get()
                ->map(fn (User $user) => [
                    'cuentas_id' => $user->cuentas_id,
                    ...$user->only(UpdateAccessRequest::FIELDS),
                    'syndicate_ids' => $syndicates ? $user->syndicates->pluck('id') : null,
                ]),
            ...$this->catalogs(),
        ]);
    }

    /** Aplica el mismo cambio a varias personas; lo que no viene, no se toca. A quien no se puede, se dice por qué. */
    public function updateMany(UpdateManyAccessRequest $request): JsonResponse
    {
        $changes = $request->changes();
        $users = User::query()->whereNull('deactivated_at')->whereIn('cuentas_id', $request->array('personas'))
            ->with('role.permissions')->get()->keyBy('cuentas_id');
        $changed = $errors = [];

        DB::transaction(function () use ($request, $changes, $users, &$changed, &$errors) {
            foreach ($request->array('personas') as $uuid) {
                $user = $users->get($uuid);
                $error = $user === null ? __('Aún no llega a este sistema.') : $request->errorFor($user);
                if ($error !== null) {
                    $errors[$uuid] = $error;

                    continue;
                }

                $before = $this->current($user);
                $user->forceFill($changes['campos']);
                // Otra región sin decir el estado: el que tenía ya no corresponde.
                if ($user->isDirty('region_id') && ! isset($changes['campos']['state_id'])) {
                    $user->state_id = null;
                }
                $user->save();

                if ($changes['sindicatos'] !== [] && Brand::module('syndicates')) {
                    $user->syndicates()->sync($changes['sindicatos'], detaching: $changes['reemplazar']);
                }

                Log::info('cuentas: acceso cambiado', [
                    'actor_id' => $request->user()->id,
                    'user_id' => $user->id,
                    'en_bloque' => true,
                    'antes' => $before,
                    'despues' => $this->current($user),
                ]);
                $changed[] = $uuid;
            }
        });

        return response()->json(['cambiadas' => $changed, 'errores' => (object) $errors]);
    }

    /** @return array<string, mixed> */
    private function current(User $user): array
    {
        return [
            ...$user->only(UpdateAccessRequest::FIELDS),
            'syndicate_ids' => Brand::module('syndicates') ? $user->syndicates()->pluck('syndicates.id')->all() : null,
        ];
    }

    /** @return array<string, mixed> */
    private function present(User $user): array
    {
        return ['persona' => $this->current($user), ...$this->catalogs()];
    }

    /** @return array<string, mixed> */
    private function catalogs(): array
    {
        return [
            'roles' => Role::query()->orderBy('name')->get(['id', 'name', 'description']),
            'regions' => Region::query()->orderBy('name')->get(['id', 'name']),
            'states' => State::query()->orderBy('name')->get(['id', 'name', 'region_id']),
            'departments' => Department::query()->where('is_active', true)->orderBy('position')->orderBy('name')->get(['id', 'name']),
            // Solo en marcas con sindicatos; cuentas no sabe cuáles los tienen.
            'syndicates' => Brand::module('syndicates')
                ? Syndicate::query()->where('is_active', true)->orderBy('name')->get()->map(fn (Syndicate $s) => ['id' => $s->id, 'name' => $s->label()])
                : null,
        ];
    }
}
