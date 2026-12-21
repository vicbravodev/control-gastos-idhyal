<?php

namespace App\Http\Controllers\Cuentas;

use App\Http\Requests\Cuentas\UpdateAccessRequest;
use App\Models\Department;
use App\Models\Region;
use App\Models\Role;
use App\Models\State;
use App\Models\Syndicate;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        return [
            'persona' => $this->current($user),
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
