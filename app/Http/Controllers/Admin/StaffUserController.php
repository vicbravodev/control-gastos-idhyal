<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Users\StoreStaffUserRequest;
use App\Http\Requests\Admin\Users\UpdateStaffUserRequest;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Region;
use App\Models\Role;
use App\Models\Syndicate;
use App\Models\User;
use App\Support\Brand;
use App\Support\Cuentas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class StaffUserController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('manageStaffDirectory', User::class);

        $status = $request->query('status') === 'deactivated' ? 'deactivated' : 'active';
        $base = User::query()->when(
            $status === 'deactivated',
            fn ($q) => $q->whereNotNull('deactivated_at'),
            fn ($q) => $q->whereNull('deactivated_at'),
        );

        $users = (clone $base)
            ->with(['role:id,slug,name', 'region:id,name,code', 'state:id,name,code', 'department:id,name,code'])
            ->when($request->query('search'), fn ($q, $search) => $q->where(fn ($sub) => $sub->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->when($request->query('role'), fn ($q, $roleId) => $q->where('role_id', $roleId))
            ->when($request->query('department'), fn ($q, $departmentId) => $q->where('department_id', $departmentId))
            ->orderBy('name')
            ->get()
            ->map(fn (User $u): array => $this->presentUserRow($u));

        return Inertia::render('admin/users/index', [
            'users' => $users,
            'filters' => [
                'search' => $request->query('search', ''),
                'role' => $request->query('role', ''),
                'department' => $request->query('department', ''),
                'status' => $status,
            ],
            // Conteos por rol de quienes están en la vista (activos o de baja), y cuántos hay de baja.
            'roleCounts' => (clone $base)->whereNotNull('role_id')->groupBy('role_id')->selectRaw('role_id, count(*) as n')->pluck('n', 'role_id'),
            'statusCounts' => [
                'active' => User::query()->whereNull('deactivated_at')->count(),
                'deactivated' => User::query()->whereNotNull('deactivated_at')->count(),
            ],
            'roles' => Role::query()->orderBy('name')->get(['id', 'name'])->map(fn ($r) => ['value' => (string) $r->id, 'label' => $r->name]),
            'departments' => Department::query()->where('is_active', true)->orderBy('position')->orderBy('name')->get(['id', 'name'])->map(fn ($d) => ['value' => (string) $d->id, 'label' => $d->name]),
        ]);
    }

    public function create(): Response|SymfonyResponse
    {
        $this->authorize('manageStaffDirectory', User::class);

        // Con cuentas, las altas se hacen allá; aquí llegan sin rol y se les asigna.
        if (Cuentas::enabled()) {
            return Inertia::location(Cuentas::url('usuarios/nuevo'));
        }

        return Inertia::render('admin/users/create', $this->formShared());
    }

    public function store(StoreStaffUserRequest $request): RedirectResponse
    {
        abort_if(Cuentas::enabled(), 404);

        User::query()->create([
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
            'username' => $request->filled('username')
                ? $request->string('username')->toString()
                : null,
            'phone' => $request->filled('phone')
                ? $request->string('phone')->toString()
                : null,
            'gender' => $request->filled('gender') ? $request->string('gender')->toString() : null,
            'password' => Hash::make($request->string('password')->toString()),
            'role_id' => $request->filled('role_id') ? $request->integer('role_id') : null,
            'region_id' => $request->filled('region_id') ? $request->integer('region_id') : null,
            'state_id' => $request->filled('state_id') ? $request->integer('state_id') : null,
            'department_id' => $request->filled('department_id') ? $request->integer('department_id') : null,
            'hire_date' => $request->date('hire_date'),
        ]);

        return redirect()
            ->route('admin.users.index')
            ->with('status', __('Usuario creado.'));
    }

    public function edit(User $user): Response
    {
        $this->authorize('manageStaffDirectory', User::class);

        $user->load(['role:id,slug,name', 'region:id,name,code', 'state:id,name,code,region_id', 'department:id,name,code']);

        return Inertia::render('admin/users/edit', array_merge($this->formShared(), [
            'user' => $this->presentUserRow($user),
            'syndicateIds' => $user->syndicates()->pluck('syndicates.id'),
            'isSelf' => $user->is(auth()->user()),
        ]));
    }

    public function update(UpdateStaffUserRequest $request, User $user): RedirectResponse
    {
        $fromCuentas = Cuentas::enabled();

        $user->update([
            // Con cuentas, nombre y correo se cambian allá.
            'name' => $fromCuentas ? $user->name : $request->string('name')->toString(),
            'email' => $fromCuentas ? $user->email : $request->string('email')->toString(),
            'username' => $request->filled('username')
                ? $request->string('username')->toString()
                : null,
            'phone' => $request->filled('phone')
                ? $request->string('phone')->toString()
                : null,
            'gender' => $request->filled('gender') ? $request->string('gender')->toString() : null,
            'role_id' => $request->filled('role_id') ? $request->integer('role_id') : null,
            'region_id' => $request->filled('region_id') ? $request->integer('region_id') : null,
            'state_id' => $request->filled('state_id') ? $request->integer('state_id') : null,
            'department_id' => $request->filled('department_id') ? $request->integer('department_id') : null,
            'hire_date' => $request->filled('hire_date') ? $request->date('hire_date') : null,
        ]);

        if (Brand::module('syndicates') && $request->has('syndicate_ids')) {
            $user->syndicates()->sync($request->array('syndicate_ids'));
        }

        return redirect()
            ->route('admin.users.index')
            ->with('status', __('Usuario actualizado.'));
    }

    public function deactivate(Request $request, User $user): RedirectResponse|SymfonyResponse
    {
        $this->authorize('manageStaffDirectory', User::class);

        // Con cuentas, el acceso se quita y se devuelve allá; si no, el siguiente aviso lo desharía.
        if (Cuentas::enabled()) {
            return Inertia::location(Cuentas::url('usuarios'));
        }
        abort_if($user->is($request->user()), 422, __('No puedes darte de baja a ti mismo.'));

        $user->forceFill(['deactivated_at' => now()])->save();

        return back()->with('status', __(':name quedó dado de baja. Ya no puede entrar.', ['name' => $user->name]));
    }

    public function reactivate(User $user): RedirectResponse|SymfonyResponse
    {
        $this->authorize('manageStaffDirectory', User::class);

        // Con cuentas, el acceso se quita y se devuelve allá; si no, el siguiente aviso lo desharía.
        if (Cuentas::enabled()) {
            return Inertia::location(Cuentas::url('usuarios'));
        }

        $user->forceFill(['deactivated_at' => null])->save();

        return back()->with('status', __(':name puede volver a entrar.', ['name' => $user->name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function formShared(): array
    {
        return [
            // Con la descripción y los permisos, para el panel "Con el rol elegido".
            'roles' => Role::query()->with('permissions:id,name')->orderBy('name')->get(['id', 'slug', 'name', 'description'])
                ->map(fn (Role $r): array => [
                    'id' => $r->id,
                    'slug' => $r->slug,
                    'name' => $r->name,
                    'description' => $r->description,
                    'permissions' => $r->permissions->pluck('name')->sort()->values(),
                ]),
            'permissionsTotal' => Permission::query()->count(),
            'regions' => Region::query()->orderBy('name')->get(['id', 'name', 'code']),
            'departments' => Department::query()->where('is_active', true)->orderBy('position')->orderBy('name')->get(['id', 'name', 'code']),
            // Solo en marcas con sindicatos: a cuáles entra la persona (los que ve en recibos y solicitudes).
            'syndicates' => Brand::module('syndicates')
                ? Syndicate::query()->where('is_active', true)->orderBy('name')->get()->map(fn (Syndicate $s): array => ['id' => $s->id, 'name' => $s->label()])
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentUserRow(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'username' => $u->username,
            'phone' => $u->phone,
            'gender' => $u->gender?->value,
            'role_id' => $u->role_id,
            'region_id' => $u->region_id,
            'state_id' => $u->state_id,
            'department_id' => $u->department_id,
            'role' => $u->role !== null
                ? $u->role->only(['id', 'slug', 'name'])
                : null,
            'region' => $u->region !== null
                ? $u->region->only(['id', 'name', 'code'])
                : null,
            'state' => $u->state !== null
                ? $u->state->only(['id', 'name', 'code', 'region_id'])
                : null,
            'department' => $u->department !== null
                ? $u->department->only(['id', 'name', 'code'])
                : null,
            'hire_date' => $u->hire_date?->toDateString(),
            'deactivated_at' => $u->deactivated_at?->toIso8601String(),
        ];
    }
}
