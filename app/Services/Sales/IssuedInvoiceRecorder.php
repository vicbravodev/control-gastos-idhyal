<?php

namespace App\Services\Sales;

use App\Models\Attachment;
use App\Models\ClientService;
use App\Models\IssuedInvoice;
use App\Models\Sat69bTaxpayer;
use App\Models\User;
use App\Services\ExpenseReports\CfdiComprobante;
use App\Services\ExpenseReports\CfdiComprobanteValidator;
use App\Services\ExpenseReports\Exceptions\InvalidExpenseReportException;
use App\Services\Sat\CfdiSatVerifier;
use App\Services\Sat\SatCfdiExpression;
use App\Services\Sat\SatCfdiStatusClient;
use App\Services\Sat\SatServiceUnavailableException;
use App\Support\Brand;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Registra una factura que la empresa emitió: lee el XML (si lo hay), revisa que la emitió
 * la empresa y que es para el cliente del servicio, consulta el SAT y guarda los archivos.
 */
final class IssuedInvoiceRecorder
{
    public function __construct(
        private readonly CfdiComprobanteValidator $validator,
        private readonly SatCfdiStatusClient $sat,
    ) {}

    /**
     * @param  array{folio?: ?string, issued_on?: ?string, total_cents?: ?int}  $manual  datos de una factura sin XML
     *
     * @throws ValidationException
     */
    public function record(ClientService $service, User $user, ?UploadedFile $xml, ?UploadedFile $pdf, array $manual = []): IssuedInvoice
    {
        $attributes = $xml !== null
            ? $this->fromXml($service, $xml)
            : [
                'folio' => $manual['folio'] ?? null,
                'issued_at' => $manual['issued_on'] ?? null,
                'total_cents' => (int) ($manual['total_cents'] ?? 0),
            ];

        return DB::transaction(function () use ($service, $user, $xml, $pdf, $attributes): IssuedInvoice {
            $invoice = IssuedInvoice::query()->create([
                ...$attributes,
                'client_service_id' => $service->id,
                'created_by_user_id' => $user->id,
            ]);

            $client = $service->client;
            if ($client->rfc === null && $invoice->receptor_rfc !== null) {
                $client->update(['rfc' => $invoice->receptor_rfc]);
            }

            foreach (array_filter([$xml, $pdf]) as $file) {
                $this->attach($invoice, $service, $user, $file);
            }

            return $invoice;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function fromXml(ClientService $service, UploadedFile $file): array
    {
        try {
            $cfdi = $this->validator->parseXml((string) $file->getContent());
        } catch (InvalidExpenseReportException $e) {
            throw ValidationException::withMessages(['xml' => $e->getMessage()]);
        }

        if ($cfdi->uuid === null) {
            throw ValidationException::withMessages(['xml' => __('El XML no está timbrado por el SAT (no trae folio fiscal).')]);
        }

        $ownRfc = config('expense_reports.cfdi.expected_receiver_rfc');
        if (filled($ownRfc) && strcasecmp((string) $cfdi->emisorRfc, (string) $ownRfc) !== 0) {
            throw ValidationException::withMessages(['xml' => __('Esta factura no la emitió :brand (el emisor es :rfc).', [
                'brand' => Brand::current()['name'],
                'rfc' => $cfdi->emisorRfc ?? '—',
            ])]);
        }

        $client = $service->client;
        if ($client->rfc !== null && strcasecmp((string) $cfdi->receptorRfc, $client->rfc) !== 0) {
            throw ValidationException::withMessages(['xml' => __('La factura es para el RFC :rfc, no para :client (:client_rfc).', [
                'rfc' => $cfdi->receptorRfc ?? '—',
                'client' => $client->name,
                'client_rfc' => $client->rfc,
            ])]);
        }

        $duplicate = IssuedInvoice::withTrashed()->where('cfdi_uuid', $cfdi->uuid)->with('service.client')->first();
        if ($duplicate !== null) {
            throw ValidationException::withMessages(['xml' => __('Esta factura ya está registrada en el servicio «:service» de :client.', [
                'service' => $duplicate->service?->name ?? '—',
                'client' => $duplicate->service?->client?->name ?? '—',
            ])]);
        }

        return [
            'cfdi_uuid' => $cfdi->uuid,
            'serie' => $cfdi->serie,
            'folio' => $cfdi->folio,
            'issued_at' => $cfdi->fecha,
            'total_cents' => $cfdi->totalCents,
            'receptor_rfc' => $cfdi->receptorRfc !== null ? strtoupper($cfdi->receptorRfc) : null,
            'receptor_nombre' => $cfdi->receptorNombre,
            'metodo_pago' => $cfdi->metodoPago,
            'forma_pago' => $cfdi->formaPago,
            'conceptos' => $cfdi->conceptos,
            ...$this->satCheck($cfdi),
        ];
    }

    /**
     * Estado del CFDI en el SAT y situación del cliente en la lista 69-B. Nunca lanza por fallas del SAT.
     *
     * @return array<string, mixed>
     */
    private function satCheck(CfdiComprobante $cfdi): array
    {
        $receptor69b = Sat69bTaxpayer::situationFor($cfdi->receptorRfc);
        $out = ['sat_receptor_69b' => $receptor69b?->isRisk() ? $receptor69b : null];

        $expression = SatCfdiExpression::for($cfdi);
        if (! CfdiSatVerifier::enabled() || $expression === null) {
            return $out;
        }

        try {
            $status = $this->sat->consult($expression);
        } catch (SatServiceUnavailableException $e) {
            Log::warning('No se pudo consultar en el SAT una factura emitida.', ['uuid' => $cfdi->uuid, 'error' => $e->getMessage()]);

            return $out;
        }

        return [...$out, 'sat_estado' => $status->estado, 'sat_efos' => $status->efos, 'sat_checked_at' => now()];
    }

    private function attach(IssuedInvoice $invoice, ClientService $service, User $user, UploadedFile $file): void
    {
        $path = $file->store($service->filesDirectory('facturas/'.$invoice->id));
        if ($path === false) {
            throw new \RuntimeException(__('No se pudo guardar el archivo de la factura.'));
        }

        Attachment::query()->create([
            'attachable_type' => $invoice->getMorphClass(),
            'attachable_id' => $invoice->getKey(),
            'uploaded_by_user_id' => $user->id,
            'disk' => config('filesystems.default'),
            'path' => $path,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->getSize(),
        ]);
    }
}
