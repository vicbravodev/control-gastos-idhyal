<?php

namespace App\Services\Sales;

use App\Enums\SaleEvidenceKind;
use App\Enums\SaleProof;
use App\Enums\Sat69bSituacion;
use App\Enums\SatCfdiEstado;
use App\Models\IssuedInvoice;
use App\Models\IssuedInvoiceEvidence;
use App\Support\DocumentFormat;

/**
 * Qué le falta al expediente de una factura emitida y qué avisos tiene.
 * Cada factura debe probar el acuerdo con el cliente, la entrega del servicio y el cobro.
 */
final class SaleMateriality
{
    // Una factura sin cobro después de este plazo es un foco rojo de operación simulada.
    public const UNCOLLECTED_DAYS = 60;

    /**
     * @return list<SaleProof>
     */
    public static function missing(IssuedInvoice $invoice): array
    {
        $invoice->loadMissing('evidence.attachment');

        $covered = $invoice->evidence
            ->filter(fn (IssuedInvoiceEvidence $e): bool => $e->attachment !== null || ($e->kind === SaleEvidenceKind::Cobro && filled($e->note)))
            ->map(fn (IssuedInvoiceEvidence $e): ?SaleProof => $e->kind->proves())
            ->filter()
            ->all();

        if ($invoice->collected_on !== null) {
            $covered[] = SaleProof::Cobro;
        }

        return array_values(array_filter(
            SaleProof::cases(),
            fn (SaleProof $p): bool => ! in_array($p, $covered, true),
        ));
    }

    /**
     * @return list<string>
     */
    public static function warnings(IssuedInvoice $invoice): array
    {
        $warnings = [];

        if ($invoice->sat_estado === SatCfdiEstado::Cancelado) {
            $warnings[] = __('El SAT reporta esta factura como cancelada.');
        } elseif ($invoice->sat_estado === SatCfdiEstado::NoEncontrado) {
            $warnings[] = __('El SAT no encontró esta factura. Revisa que los datos coincidan.');
        } elseif ($invoice->cfdi_uuid === null) {
            $warnings[] = __('Sin XML: no se puede revisar la factura en el SAT. Sube el XML cuando lo tengas.');
        } elseif ($invoice->sat_estado === null) {
            $warnings[] = __('Falta confirmar el estado de la factura con el SAT.');
        }

        if ($invoice->sat_receptor_69b === Sat69bSituacion::Definitivo) {
            $warnings[] = __('El cliente está en la lista definitiva 69-B del SAT (operaciones inexistentes).');
        } elseif ($invoice->sat_receptor_69b === Sat69bSituacion::Presunto) {
            $warnings[] = __('El cliente aparece como presunto en la lista 69-B del SAT.');
        }

        if ($invoice->collected_on === null && $invoice->issued_at !== null && $invoice->issued_at->lt(now()->subDays(self::UNCOLLECTED_DAYS))) {
            $warnings[] = __('Lleva más de :days días sin cobro registrado.', ['days' => self::UNCOLLECTED_DAYS]);
        }

        if ($invoice->collected_amount_cents !== null && $invoice->collected_amount_cents !== $invoice->total_cents) {
            $warnings[] = __('Se cobró :collected de :total facturados.', [
                'collected' => DocumentFormat::money($invoice->collected_amount_cents),
                'total' => DocumentFormat::money($invoice->total_cents),
            ]);
        }

        return $warnings;
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(IssuedInvoice $invoice): array
    {
        $invoice->loadMissing(['evidence.attachment', 'evidence.uploadedBy', 'attachments']);

        return [
            'id' => $invoice->id,
            'label' => $invoice->label(),
            'cfdi_uuid' => $invoice->cfdi_uuid,
            'issued_at' => $invoice->issued_at?->toIso8601String(),
            'total_cents' => $invoice->total_cents,
            'receptor_rfc' => $invoice->receptor_rfc,
            'metodo_pago' => $invoice->metodo_pago,
            'sat_estado' => $invoice->sat_estado?->value,
            'sat_estado_label' => $invoice->sat_estado?->label(),
            'collected_on' => $invoice->collected_on?->toDateString(),
            'collected_amount_cents' => $invoice->collected_amount_cents,
            'payment_reference' => $invoice->payment_reference,
            'files' => $invoice->attachments->map(fn ($a): array => [
                'id' => $a->id,
                'name' => $a->original_filename,
                'kind' => str_ends_with(strtolower((string) $a->original_filename), '.xml') ? 'xml' : 'pdf',
            ])->values()->all(),
            'evidence' => $invoice->evidence->sortBy('id')->map(fn (IssuedInvoiceEvidence $e): array => [
                'id' => $e->id,
                'kind' => $e->kind->value,
                'label' => $e->kind->label(),
                'note' => $e->note,
                'file' => $e->attachment?->original_filename,
                'by' => $e->uploadedBy?->name,
                'created_at' => $e->created_at?->toIso8601String(),
            ])->values()->all(),
            'missing' => array_map(fn (SaleProof $p): string => $p->label(), self::missing($invoice)),
            'warnings' => self::warnings($invoice),
        ];
    }
}
