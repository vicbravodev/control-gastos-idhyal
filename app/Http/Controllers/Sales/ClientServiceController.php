<?php

namespace App\Http\Controllers\Sales;

use App\Enums\SaleEvidenceKind;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientService;
use App\Models\IssuedInvoice;
use App\Services\Sales\SaleMateriality;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Servicios que se le dan a una empresa cliente; cada uno junta sus facturas emitidas. */
class ClientServiceController extends Controller
{
    public function store(Request $request, Client $client): RedirectResponse
    {
        $service = $client->services()->create([
            ...$this->validated($request),
            'created_by_user_id' => $request->user()->id,
        ]);

        return redirect()->route('sales.services.show', $service)->with('status', __('Servicio registrado.'));
    }

    public function show(Request $request, ClientService $service): Response
    {
        $service->load(['client', 'invoices' => fn ($q) => $q->orderByDesc('issued_at')->orderByDesc('id')]);

        return Inertia::render('sales/services/show', [
            'service' => [
                'id' => $service->id,
                'name' => $service->name,
                'description' => $service->description,
                'starts_on' => $service->starts_on?->toDateString(),
                'ends_on' => $service->ends_on?->toDateString(),
                'amount_cents' => $service->amount_cents,
                'client' => ['id' => $service->client->id, 'name' => $service->client->name, 'rfc' => $service->client->rfc],
            ],
            'invoices' => $service->invoices->map(fn (IssuedInvoice $i): array => SaleMateriality::present($i))->values(),
            'evidenceKinds' => SaleEvidenceKind::options(),
            'canManage' => $request->user()->hasPermission('sales.manage'),
        ]);
    }

    public function update(Request $request, ClientService $service): RedirectResponse
    {
        $service->update($this->validated($request));

        return back()->with('status', __('Servicio actualizado.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'amount_cents' => ['nullable', 'integer', 'min:0'],
        ], [
            'ends_on.after_or_equal' => __('El fin no puede ser antes del inicio.'),
        ], ['name' => __('nombre del servicio')]);

        // Un monto en cero es «sin monto acordado».
        $data['amount_cents'] = ($data['amount_cents'] ?? 0) > 0 ? $data['amount_cents'] : null;

        return $data;
    }
}
