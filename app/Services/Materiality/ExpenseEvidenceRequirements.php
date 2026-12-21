<?php

namespace App\Services\Materiality;

use App\Enums\EvidenceKind;
use App\Enums\EvidenceProfile;
use App\Enums\ExpenseReportDocumentType;
use App\Enums\ExpenseReportStatus;
use App\Models\ExpenseReport;
use App\Models\ExpenseReportEvidence;
use App\Models\ExpenseRequest;
use App\Models\User;
use App\Support\Brand;

/**
 * Qué evidencia de materialidad pide cada comprobación, según el perfil del concepto,
 * y cuál falta. Solo aplica en marcas con `requires_expense_evidence`.
 */
final class ExpenseEvidenceRequirements
{
    public static function enabled(): bool
    {
        return Brand::current()['requires_expense_evidence'];
    }

    public static function profileFor(ExpenseRequest $expenseRequest): EvidenceProfile
    {
        $expenseRequest->loadMissing('expenseConcept');

        return $expenseRequest->expenseConcept?->evidence_profile ?? EvidenceProfile::Ninguno;
    }

    /**
     * @return list<EvidenceKind>
     */
    public static function requiredKinds(ExpenseReport $report): array
    {
        if (! self::enabled()) {
            return [];
        }

        $report->loadMissing('expenseRequest');
        $kinds = self::profileFor($report->expenseRequest)->requiredKinds();

        if ($report->document_type === ExpenseReportDocumentType::Recibo) {
            $kinds[] = EvidenceKind::MotivoSinCfdi;
        }

        return $kinds;
    }

    /**
     * @return list<EvidenceKind>
     */
    public static function recommendedKinds(ExpenseReport $report): array
    {
        if (! self::enabled()) {
            return [];
        }

        $report->loadMissing('expenseRequest');

        return self::profileFor($report->expenseRequest)->recommendedKinds();
    }

    /**
     * @return list<EvidenceKind>
     */
    public static function missingKinds(ExpenseReport $report): array
    {
        $report->loadMissing('evidence.attachment');

        return array_values(array_filter(
            self::requiredKinds($report),
            fn (EvidenceKind $kind): bool => ! $report->evidence->contains(
                fn (ExpenseReportEvidence $e): bool => $e->kind === $kind && self::satisfies($e),
            ),
        ));
    }

    public static function satisfies(ExpenseReportEvidence $evidence): bool
    {
        return $evidence->kind->acceptsNoteOnly() ? $evidence->hasContent() : $evidence->attachment !== null;
    }

    /**
     * Mensaje para quien intenta enviar o aprobar con evidencia faltante, o null si está completa.
     *
     * @param  iterable<ExpenseReport>  $reports
     */
    public static function missingMessage(iterable $reports): ?string
    {
        $lines = [];
        foreach ($reports as $index => $report) {
            $missing = self::missingKinds($report);
            if ($missing === []) {
                continue;
            }

            $name = $report->label ?? $report->cfdi_emisor_nombre ?? __('Comprobación :n', ['n' => $index + 1]);
            $lines[] = $name.': '.implode(', ', array_map(fn (EvidenceKind $k): string => mb_lcfirst($k->label()), $missing));
        }

        return $lines === []
            ? null
            : __('Falta evidencia obligatoria. :detail.', ['detail' => implode('; ', $lines)]);
    }

    /**
     * Quién puede agregar o quitar evidencia ahora. Lo aprobado queda congelado.
     */
    public static function canEdit(User $user, ExpenseReport $report): bool
    {
        $report->loadMissing('expenseRequest');
        $expenseRequest = $report->expenseRequest;

        if ($expenseRequest === null || $user->id !== $expenseRequest->user_id) {
            return false;
        }

        if (in_array($report->status, [ExpenseReportStatus::Submitted, ExpenseReportStatus::Rejected], true)) {
            return true;
        }

        // Un reembolso entra directo a revisión: mientras se revisa, aún puede completar su evidencia.
        return $expenseRequest->is_reimbursement && $report->status === ExpenseReportStatus::AccountingReview;
    }
}
