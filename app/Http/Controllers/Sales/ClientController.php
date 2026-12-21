<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientService;
use App\Models\IssuedInvoice;
use App\Services\Sales\SaleMateriality;
use App\Support\Informes;
use App\Support\InformesException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Catálogo de empresas cliente: elegidas de informe mensual o dadas de alta aquí. */
class ClientController extends Controller
{
    public function index(Request $request): Response
    {
        $clients = Client::query()
            ->withCount('services')
            ->orderByDesc('is_active')->orderBy('name')
            ->get();

        return Inertia::render('sales/clients/index', [
            'clients' => $clients->map(fn (Client $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'rfc' => $c->rfc,
                'is_active' => $c->is_active,
                'from_informes' => $c->informes_id !== null,
                'services_count' => $c->services_count,
            ]),
            'canManage' => $request->user()->hasPermission('sales.manage'),
            // Empresas de informe mensual que aún no están en el catálogo (para elegirlas).
            'informes' => Inertia::optional(fn (): array => $this->informesOptions($clients)),
            'informesEnabled' => Informes::enabled(),
        ]);
    }

    public function show(Client $client): Response
    {
        $services = $client->services()->with(['invoices.evidence.attachment'])->orderByDesc('starts_on')->orderByDesc('id')->get();

        return Inertia::render('sales/clients/show', [
            'client' => ['id' => $client->id, 'name' => $client->name, 'rfc' => $client->rfc, 'is_active' => $client->is_active, 'from_informes' => $client->informes_id !== null],
            'services' => $services->map(fn (ClientService $s): array => [
                'id' => $s->id,
                'name' => $s->name,
                'starts_on' => $s->starts_on?->toDateString(),
                'ends_on' => $s->ends_on?->toDateString(),
                'amount_cents' => $s->amount_cents,
                'invoices_count' => $s->invoices->count(),
                'invoiced_cents' => (int) $s->invoices->sum('total_cents'),
                'incomplete_count' => $s->invoices->filter(fn (IssuedInvoice $i): bool => SaleMateriality::missing($i) !== [])->count(),
            ]),
            'canManage' => request()->user()->hasPermission('sales.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($request->filled('informes_id')) {
            return $this->storeFromInformes($request);
        }

        $this->normalizeRfc($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'rfc' => ['nullable', 'string', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z\d]{3}$/u', Rule::unique('clients', 'rfc')],
        ], [
            'rfc.regex' => __('El RFC no tiene un formato válido.'),
            'rfc.unique' => __('Ya hay una empresa con ese RFC.'),
        ], ['name' => __('razón social')]);

        $client = Client::query()->create([
            'name' => trim($data['name']),
            'rfc' => filled($data['rfc'] ?? null) ? mb_strtoupper(trim($data['rfc'])) : null,
            'created_by_user_id' => $request->user()->id,
        ]);

        return redirect()->route('sales.clients.show', $client)->with('status', __('Empresa registrada.'));
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        $this->normalizeRfc($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'rfc' => ['nullable', 'string', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z\d]{3}$/u', Rule::unique('clients', 'rfc')->ignore($client->id)],
            'is_active' => ['boolean'],
        ], [
            'rfc.regex' => __('El RFC no tiene un formato válido.'),
            'rfc.unique' => __('Ya hay una empresa con ese RFC.'),
        ]);

        $client->update([
            'name' => trim($data['name']),
            'rfc' => filled($data['rfc'] ?? null) ? mb_strtoupper(trim($data['rfc'])) : null,
            'is_active' => $data['is_active'] ?? $client->is_active,
        ]);

        return back()->with('status', __('Empresa actualizada.'));
    }

    private function normalizeRfc(Request $request): void
    {
        if ($request->filled('rfc')) {
            $request->merge(['rfc' => mb_strtoupper(trim($request->string('rfc')->toString()))]);
        }
    }

    private function storeFromInformes(Request $request): RedirectResponse
    {
        abort_unless(Informes::enabled(), 404);
        $request->validate(['informes_id' => ['required', 'integer', Rule::unique('clients', 'informes_id')]], [
            'informes_id.unique' => __('Esa empresa ya está en el catálogo.'),
        ]);

        try {
            $company = collect(Informes::allCompanies())->firstWhere('id', $request->integer('informes_id'));
        } catch (InformesException $e) {
            return back()->withErrors(['informes_id' => $e->getMessage()]);
        }

        if ($company === null) {
            return back()->withErrors(['informes_id' => __('Esa empresa ya no está activa en informe mensual.')]);
        }

        $client = Client::query()->create([
            'informes_id' => $company['id'],
            'name' => $company['name'],
            'created_by_user_id' => $request->user()->id,
        ]);

        return redirect()->route('sales.clients.show', $client)->with('status', __('Empresa agregada desde informe mensual.'));
    }

    /**
     * @param  Collection<int, Client>  $clients
     * @return array{options: list<array{id: int, name: string}>, error: ?string}
     */
    private function informesOptions($clients): array
    {
        if (! Informes::enabled()) {
            return ['options' => [], 'error' => null];
        }

        try {
            $taken = $clients->pluck('informes_id')->filter()->all();

            return [
                'options' => collect(Informes::allCompanies())
                    ->reject(fn (array $c): bool => in_array($c['id'], $taken, true))
                    ->map(fn (array $c): array => ['id' => $c['id'], 'name' => $c['name'].($c['branch'] ? ' · '.$c['branch'] : '')])
                    ->sortBy('name')->values()->all(),
                'error' => null,
            ];
        } catch (InformesException $e) {
            return ['options' => [], 'error' => $e->getMessage()];
        }
    }
}
