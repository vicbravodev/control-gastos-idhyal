<?php

namespace App\Http\Middleware;

use App\Enums\UserGender;
use App\Models\ApprovalPolicy;
use App\Models\Syndicate;
use App\Services\Inbox\PendingInbox;
use App\Support\AppMode;
use App\Support\Brand;
use App\Support\Cuentas;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        if (AppMode::cuentas()) {
            return $this->shareForCuentas($request);
        }

        $user = $request->user();
        $authUser = null;

        if ($user !== null) {
            $user->loadMissing(['role', 'role.permissions:id,slug']);
            $payload = $user->toArray();
            $payload['role'] = $user->role !== null
                ? $user->role->only(['id', 'slug', 'name'])
                : null;
            $payload['permissions'] = $user->permissionSlugs();
            $payload['has_expense_request_oversight'] = $user->hasExpenseRequestOversight();
            $payload['can_manage_budgets'] = $user->hasPermission('budget.manage');
            $payload['can_manage_approval_policies'] = $user->can('viewAny', ApprovalPolicy::class);
            $payload['can_manage_roles'] = $user->hasPermission('admin.roles.manage');
            $payload['can_view_reports'] = $user->hasPermission('report.expenses.view');
            // Sección de recibos: solo en marcas con sindicatos y con alguno asignado.
            $payload['has_syndicates'] = Brand::module('syndicates') && Syndicate::query()->visibleTo($user)->exists();
            $payload['unread_notifications_count'] = $user->unreadNotifications()->count();
            $payload['greeting'] = ($user->gender ?? UserGender::PreferNotToSay)->greeting();
            $authUser = $payload;
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'brand' => Arr::only(Brand::current(), ['key', 'name', 'logo', 'logo_alt', 'modules', 'default_document_type', 'receipt_photos', 'requires_expense_evidence']),
            // Con cuentas: nombre, correo, contraseña y altas se manejan allá.
            'cuentas' => ['url' => Cuentas::enabled() ? Cuentas::url() : null],
            'auth' => [
                'user' => $authUser,
            ],
            // ponytail: arma la bandeja completa en cada página; cachear por persona si se vuelve lenta.
            'inboxCount' => fn (): int => $user === null ? 0 : count(app(PendingInbox::class)->for($user)),
            'flash' => [
                'status' => fn (): mixed => $request->session()->get('status'),
            ],
        ];
    }

    /**
     * Cuentas no tiene roles ni bandejas: solo la persona y una marca neutra con los logos de todas las empresas.
     *
     * @return array<string, mixed>
     */
    private function shareForCuentas(Request $request): array
    {
        $account = $request->user();
        $brands = config('brand.brands');
        $first = reset($brands);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'brand' => [
                'key' => 'cuentas',
                'name' => config('app.name'),
                'logo' => $first['logo'],
                'logo_alt' => $first['logo_alt'],
                'logos' => array_values(array_map(fn (array $b) => Arr::only($b, ['logo', 'logo_alt']), $brands)),
                'modules' => ['syndicates' => false, 'receipts' => false, 'sales' => false],
            ],
            'auth' => [
                'user' => $account?->only(['uuid', 'name', 'email', 'is_admin']),
            ],
            'flash' => [
                'status' => fn (): mixed => $request->session()->get('status'),
            ],
        ];
    }
}
