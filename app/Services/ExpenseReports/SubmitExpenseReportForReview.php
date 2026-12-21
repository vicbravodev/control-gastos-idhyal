<?php

namespace App\Services\ExpenseReports;

use App\Enums\DocumentEventType;
use App\Enums\ExpenseReportDocumentType;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestStatus;
use App\Models\DocumentEvent;
use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Models\User;
use App\Services\ExpenseReports\Exceptions\InvalidExpenseReportException;
use App\Services\Materiality\NoCfdiReason;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class SubmitExpenseReportForReview
{
    public function __construct(
        private readonly ExpenseReportAttachmentWriter $attachments,
        private readonly CfdiComprobanteIngestor $cfdiIngestor,
        private readonly FinishExpenseReporting $finisher,
    ) {}

    /**
     * @throws InvalidExpenseReportException
     */
    public function submit(
        ExpenseRequest $expenseRequest,
        User $actor,
        int $reportedAmountCents,
        UploadedFile $pdf,
        ?UploadedFile $xml,
        ExpenseReportDocumentType $documentType,
        ?ExpenseReport $report = null,
        ?string $label = null,
        ?string $noCfdiReason = null,
    ): ExpenseReport {
        if ($expenseRequest->user_id !== $actor->id) {
            throw new InvalidExpenseReportException(__('No puedes enviar esta comprobación.'));
        }

        // Mientras contabilidad revisa no se cargan facturas; vuelve a abrirse si algo se rechaza.
        if (! in_array($expenseRequest->status, [
            ExpenseRequestStatus::AwaitingExpenseReport,
            ExpenseRequestStatus::ExpenseReportRejected,
        ], true)) {
            throw new InvalidExpenseReportException(__('La solicitud no admite envío de comprobación en este momento.'));
        }

        // Un reembolso no tiene pago previo: la empresa paga al aprobar la comprobación.
        if (! $expenseRequest->is_reimbursement && ! $expenseRequest->payments()->exists()) {
            throw new InvalidExpenseReportException(__('La solicitud no tiene pago registrado.'));
        }

        if ($documentType === ExpenseReportDocumentType::Factura && $xml === null) {
            throw new InvalidExpenseReportException(__('Debes adjuntar el XML del CFDI cuando la comprobación es una factura.'));
        }

        if ($report !== null) {
            if ((int) $report->expense_request_id !== (int) $expenseRequest->id) {
                throw new InvalidExpenseReportException(__('La comprobación no pertenece a esta solicitud.'));
            }

            if (! in_array($report->status, [ExpenseReportStatus::Rejected, ExpenseReportStatus::Submitted], true)) {
                throw new InvalidExpenseReportException(__('La comprobación ya fue enviada o cerrada.'));
            }
        }

        $resolvedAmount = $reportedAmountCents;
        $cfdiAttributes = [
            'cfdi_uuid' => null,
            'cfdi_emisor_rfc' => null,
            'cfdi_emisor_nombre' => null,
            'cfdi_receptor_rfc' => null,
            'cfdi_receptor_nombre' => null,
            'cfdi_fecha' => null,
            'cfdi_serie' => null,
            'cfdi_folio' => null,
            'cfdi_forma_pago' => null,
            'cfdi_metodo_pago' => null,
            'cfdi_uso_cfdi' => null,
            'cfdi_conceptos' => null,
            'sat_estado' => null,
            'sat_efos' => null,
            'sat_emisor_69b' => null,
            'sat_checked_at' => null,
        ];

        $cfdiDto = null;
        if ($xml !== null) {
            $ingestion = $this->cfdiIngestor->ingest($xml, $reportedAmountCents, $report);
            $resolvedAmount = $ingestion->resolvedAmountCents;
            $cfdiAttributes = $this->cfdiIngestor->metadataAttributes($ingestion->cfdi, $ingestion->sat);
            $cfdiDto = $ingestion->cfdi;
        }

        if ($resolvedAmount <= 0) {
            throw new InvalidExpenseReportException(__('El monto comprobado es inválido.'));
        }

        $submitted = DB::transaction(function () use ($expenseRequest, $actor, $resolvedAmount, $pdf, $xml, $documentType, $report, $cfdiAttributes, $cfdiDto, $label, $noCfdiReason): ExpenseReport {
            $payload = array_merge([
                'reported_amount_cents' => $resolvedAmount,
                'document_type' => $documentType,
            ], $cfdiAttributes);

            if ($label !== null) {
                $payload['label'] = $label;
            }

            if ($report === null) {
                $report = ExpenseReport::query()->create(array_merge([
                    'expense_request_id' => $expenseRequest->id,
                    'status' => ExpenseReportStatus::Submitted,
                    'submitted_at' => now(),
                ], $payload));
            } else {
                $report->update(array_merge($payload, [
                    'status' => ExpenseReportStatus::Submitted,
                    'submitted_at' => now(),
                ]));
            }

            $report = $report->fresh();
            $this->attachments->storeKind($report, $actor, $pdf, 'pdf');

            if ($documentType === ExpenseReportDocumentType::Recibo) {
                $this->attachments->removeKind($report->fresh(), 'xml', $actor);
            } elseif ($xml !== null) {
                $report = $report->fresh();
                $this->attachments->storeKind($report, $actor, $xml, 'xml');
            }

            $report = $report->fresh();

            if ($cfdiDto !== null) {
                $this->cfdiIngestor->persistImpuestos($report->fresh(), $cfdiDto);
            } else {
                $this->cfdiIngestor->persistImpuestos($report->fresh(), new CfdiComprobante(
                    uuid: null,
                    totalCents: 0,
                    moneda: '',
                    version: '',
                    emisorRfc: null,
                    emisorNombre: null,
                    emisorRegimenFiscal: null,
                    receptorRfc: null,
                    receptorNombre: null,
                    fecha: null,
                    serie: null,
                    folio: null,
                    formaPago: null,
                    metodoPago: null,
                    usoCfdi: null,
                    conceptos: [],
                ));
            }

            // En un reembolso lo aprobado es lo comprobado; si no, el reenvío pediría ampliación.
            if ($expenseRequest->is_reimbursement) {
                $total = $expenseRequest->recognizedReportedCents();
                $expenseRequest->update([
                    'requested_amount_cents' => $total,
                    'approved_amount_cents' => $total,
                ]);
            }

            DocumentEvent::query()->create([
                'subject_type' => $expenseRequest->getMorphClass(),
                'subject_id' => $expenseRequest->getKey(),
                'event_type' => DocumentEventType::ExpenseReportUploaded,
                'actor_user_id' => $actor->id,
                'note' => '-',
                'metadata' => [
                    'expense_report_id' => $report->id,
                    'reported_amount_cents' => $resolvedAmount,
                    'document_type' => $documentType->value,
                    'cfdi_uuid' => $cfdiAttributes['cfdi_uuid'] ?? null,
                ],
            ]);

            NoCfdiReason::record($report, $actor, $documentType === ExpenseReportDocumentType::Recibo ? $noCfdiReason : null);

            return $report->fresh(['attachments']);
        });

        // Un reembolso trae una sola factura: se envía en cuanto se carga.
        if ($expenseRequest->is_reimbursement) {
            $this->finisher->finish($expenseRequest->fresh(), $actor);
        }

        return $submitted;
    }
}
