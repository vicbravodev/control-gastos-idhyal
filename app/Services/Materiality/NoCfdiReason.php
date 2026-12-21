<?php

namespace App\Services\Materiality;

use App\Enums\EvidenceKind;
use App\Models\ExpenseReport;
use App\Models\ExpenseReportEvidence;
use App\Models\User;

/**
 * El motivo por el que un recibo no tiene factura se guarda como evidencia de la comprobación.
 */
final class NoCfdiReason
{
    public static function record(ExpenseReport $report, User $actor, ?string $reason): void
    {
        $reason = $reason !== null ? trim($reason) : '';

        // Al reemplazar el archivo, el motivo anterior deja de valer.
        ExpenseReportEvidence::query()
            ->where('expense_report_id', $report->id)
            ->where('kind', EvidenceKind::MotivoSinCfdi)
            ->whereDoesntHave('attachment')
            ->delete();

        if ($reason === '') {
            return;
        }

        ExpenseReportEvidence::query()->create([
            'expense_report_id' => $report->id,
            'kind' => EvidenceKind::MotivoSinCfdi,
            'note' => $reason,
            'uploaded_by_user_id' => $actor->id,
        ]);
    }
}
