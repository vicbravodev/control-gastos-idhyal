<?php

namespace App\Services\Sat;

use App\Enums\ExpenseReportDocumentType;
use App\Enums\ExpenseReportStatus;
use App\Enums\Sat69bSituacion;
use App\Models\ExpenseReport;
use App\Services\ExpenseReports\CfdiComprobante;
use App\Services\ExpenseReports\CfdiComprobanteValidator;
use App\Services\ExpenseReports\Exceptions\InvalidExpenseReportException;
use App\Services\ExpenseReports\ExpenseReportAttachmentWriter;
use App\Services\ExpenseRequests\ExpenseRequestNotificationDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * Vuelve a revisar contra el SAT las facturas ya comprobadas y avisa a contabilidad
 * cuando una se cancela o su emisor entra a la lista 69-B.
 */
final class ExpenseReportSatRechecker
{
    public function __construct(
        private readonly CfdiSatVerifier $verifier,
        private readonly CfdiComprobanteValidator $validator,
        private readonly ExpenseReportAttachmentWriter $attachments,
        private readonly ExpenseRequestNotificationDispatcher $notifications,
    ) {}

    /**
     * @return Builder<ExpenseReport>
     */
    public function candidates(bool $onlyPending): Builder
    {
        $query = ExpenseReport::query()
            ->where('document_type', ExpenseReportDocumentType::Factura)
            ->whereNotNull('cfdi_uuid')
            ->whereIn('status', [
                ExpenseReportStatus::Submitted,
                ExpenseReportStatus::AccountingReview,
                ExpenseReportStatus::Approved,
            ]);

        if ($onlyPending) {
            return $query->whereNull('sat_checked_at');
        }

        return $query->where('cfdi_fecha', '>=', now()->subMonths((int) config('expense_reports.sat.recheck_months')));
    }

    /**
     * @return array{checked: int, alerts: int}
     */
    public function recheck(bool $onlyPending = false): array
    {
        $checked = 0;
        $alerts = 0;

        $this->candidates($onlyPending)->with('expenseRequest')->lazyById(100)->each(
            function (ExpenseReport $report) use (&$checked, &$alerts): void {
                $result = $this->recheckReport($report);
                if ($result === null) {
                    return;
                }

                $checked++;
                if ($result) {
                    $alerts++;
                }
            },
        );

        return ['checked' => $checked, 'alerts' => $alerts];
    }

    /**
     * @return bool|null true si se mandó alerta, false si no, null si no se pudo leer el XML.
     */
    public function recheckReport(ExpenseReport $report): ?bool
    {
        $cfdi = $this->storedCfdi($report);
        if ($cfdi === null) {
            return null;
        }

        $before = SatCfdiVerification::fromReport($report);
        $after = $this->verifier->verify($cfdi);

        // Si el SAT no respondió, se conserva lo último que sí se supo del estado.
        $attributes = $after->wasChecked()
            ? $after->toAttributes()
            : ['sat_emisor_69b' => $after->emisor69b];
        $report->update($attributes);

        $reason = $this->newAlertReason($before, SatCfdiVerification::fromReport($report->refresh()));
        if ($reason === null || $report->expenseRequest === null) {
            return false;
        }

        $this->notifications->notifyAccountingOnSatAlert($report->expenseRequest, $report, $reason);

        return true;
    }

    private function newAlertReason(SatCfdiVerification $before, SatCfdiVerification $after): ?string
    {
        $blocking = $after->blockingReason();
        if ($blocking !== null && $before->blockingReason() === null) {
            return $blocking;
        }

        $becamePresunto = $after->emisor69b === Sat69bSituacion::Presunto
            && $before->emisor69b !== Sat69bSituacion::Presunto
            && $blocking === null;

        return $becamePresunto
            ? __('El emisor aparece como presunto en la lista 69-B del SAT.')
            : null;
    }

    private function storedCfdi(ExpenseReport $report): ?CfdiComprobante
    {
        $attachment = $this->attachments->findVerificationAttachment($report, 'xml');
        if ($attachment === null) {
            return null;
        }

        $xml = Storage::disk($attachment->disk)->get($attachment->path);
        if ($xml === null || $xml === '') {
            return null;
        }

        try {
            return $this->validator->parseXml($xml);
        } catch (InvalidExpenseReportException) {
            return null;
        }
    }
}
