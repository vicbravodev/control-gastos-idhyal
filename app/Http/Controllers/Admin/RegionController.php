<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\CatalogCounts;
use App\Http\Requests\Admin\Regions\StoreRegionRequest;
use App\Http\Requests\Admin\Regions\UpdateRegionRequest;
use App\Models\Region;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class RegionController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', Region::class);

        $regions = Region::query()
            ->with('states:id,region_id,name')
            ->withCount(['states', 'budgets'])
            ->orderBy('name')
            ->get()
            ->map(fn (Region $r): array => [
                'id' => $r->id,
                'code' => $r->code,
                'name' => $r->name,
                'states_count' => $r->states_count,
                'state_names' => $r->states->pluck('name')->sort()->values(),
                'can_delete' => $r->states_count === 0 && $r->budgets_count === 0,
            ]);

        return Inertia::render('admin/regions/index', [
            'regions' => $regions,
            'counts' => CatalogCounts::all(),
        ]);
    }

    public function store(StoreRegionRequest $request): RedirectResponse
    {
        Region::query()->create([
            'code' => $request->string('code')->toString(),
            'name' => $request->string('name')->toString(),
        ]);

        return redirect()
            ->route('admin.regions.index')
            ->with('status', __('Región creada.'));
    }

    public function update(UpdateRegionRequest $request, Region $region): RedirectResponse
    {
        $region->update([
            'code' => $request->string('code')->toString(),
            'name' => $request->string('name')->toString(),
        ]);

        return redirect()
            ->route('admin.regions.index')
            ->with('status', __('Región actualizada.'));
    }

    public function destroy(Region $region): RedirectResponse
    {
        $this->authorize('delete', $region);

        if ($region->states()->exists()) {
            return redirect()
                ->route('admin.regions.index')
                ->withErrors([
                    'region' => __('No se puede eliminar una región que aún tiene estados. Elimine o reasigne los estados primero.'),
                ]);
        }

        if ($region->budgets()->exists()) {
            return redirect()
                ->route('admin.regions.index')
                ->withErrors([
                    'region' => __('No se puede eliminar una región con presupuestos vinculados.'),
                ]);
        }

        $region->delete();

        return redirect()
            ->route('admin.regions.index')
            ->with('status', __('Región eliminada.'));
    }
}
