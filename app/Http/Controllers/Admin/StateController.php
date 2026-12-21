<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\CatalogCounts;
use App\Http\Requests\Admin\States\StoreStateRequest;
use App\Http\Requests\Admin\States\UpdateStateRequest;
use App\Models\Region;
use App\Models\State;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class StateController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', State::class);

        $states = State::query()
            ->with('region:id,name,code')
            ->withCount('budgets')
            ->orderBy('name')
            ->get()
            ->map(fn (State $s): array => [
                'id' => $s->id,
                'code' => $s->code,
                'name' => $s->name,
                'region' => $s->region !== null
                    ? [
                        'id' => $s->region->id,
                        'name' => $s->region->name,
                        'code' => $s->region->code,
                    ]
                    : null,
                'can_delete' => $s->budgets_count === 0,
            ]);

        return Inertia::render('admin/states/index', [
            'states' => $states,
            'counts' => CatalogCounts::all(),
            'regions' => Region::query()->orderBy('name')->get(['id', 'name', 'code'])->map(fn ($r) => ['value' => (string) $r->id, 'label' => $r->name]),
        ]);
    }

    public function store(StoreStateRequest $request): RedirectResponse
    {
        State::query()->create([
            'region_id' => $request->integer('region_id'),
            'code' => $request->string('code')->toString(),
            'name' => $request->string('name')->toString(),
        ]);

        return redirect()
            ->route('admin.states.index')
            ->with('status', __('Estado creado.'));
    }

    public function update(UpdateStateRequest $request, State $state): RedirectResponse
    {
        $state->update([
            'region_id' => $request->integer('region_id'),
            'code' => $request->string('code')->toString(),
            'name' => $request->string('name')->toString(),
        ]);

        return redirect()
            ->route('admin.states.index')
            ->with('status', __('Estado actualizado.'));
    }

    public function destroy(State $state): RedirectResponse
    {
        $this->authorize('delete', $state);

        if ($state->budgets()->exists()) {
            return redirect()
                ->route('admin.states.index')
                ->withErrors([
                    'state' => __('No se puede eliminar un estado con presupuestos vinculados.'),
                ]);
        }

        $state->delete();

        return redirect()
            ->route('admin.states.index')
            ->with('status', __('Estado eliminado.'));
    }

}
