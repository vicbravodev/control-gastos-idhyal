<?php

namespace App\Services\ExpenseReports;

use App\Enums\ApprovalInstanceStatus;
use App\Enums\DocumentEventType;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestApprovalReason;
use App\Enums\ExpenseRequestStatus;
use App\Enums\SettlementStatus;
use App\Models\DocumentEvent;
use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Models\Settlement;
use App\Models\User;
use App\Services\Budgets\ExpenseRequestBudgetLedgerWriter;

/**
 * Cierra la revisión de comprobantes cuando ya no falta nada: el solicitante
 * terminó de comprobar, contabilidad decidió cada factura y no hay ampliación
 * pendiente. Se llama al aprobar o rechazar una factura y al resolver una ampliación.
 */
final class ExpenseRequestSettler
{
    public function __construct(
        private readonly ExpenseRequestBudgetLedgerWriter $budgetLedger,
    ) {}

    /**
     * Debe correr dentro de una transacción.
     */
    public function settleIfReady(ExpenseRequest $expenseRequest, User $actor): ?Settlement
    {
        // Bloquea la solicitud: dos revisores decidiendo a la vez no deben dejarla sin liquidar.
        ExpenseRequest::query()->whereKey($expenseRequest->id)->lockForUpdate()->first();
        $expenseRequest->refresh();
        $expenseRequest->load(['expenseReports', 'approvals', 'payments', 'settlement']);

        if ($expenseRequest->status !== ExpenseRequestStatus::ExpenseReportInReview) {
            return null;
        }

        $reports = $expenseRequest->expenseReports
            ->reject(fn (ExpenseReport $r) => $r->status === ExpenseReportStatus::Cancelled);

        if ($reports->isEmpty() || $reports->contains(fn (ExpenseReport $r) => $r->status === ExpenseReportStatus::AccountingReview)) {
            return null;
        }

        // Alguna factura rechazada: vuelve al solicitante para corregirla o quitarla.
        if ($reports->contains(fn (ExpenseReport $r) => $r->status !== ExpenseReportStatus::Approved)) {
            $expenseRequest->update(['status' => ExpenseRequestStatus::ExpenseReportRejected]);

            return null;
        }

        $hasPendingOverCap = $expenseRequest->approvals->contains(
            fn ($a) => ($a->reason ?? ExpenseRequestApprovalReason::Initial) === ExpenseRequestApprovalReason::OverCapExtension
                && $a->status === ApprovalInstanceStatus::Pending,
        );
        if ($hasPendingOverCap) {
            return null;
        }

        if ($expenseRequest->settlement !== null) {
            return $expenseRequest->settlement;
        }

        $approved = (int) ($expenseRequest->approved_amount_cents ?? 0);
        $reportedCents = $expenseRequest->recognizedReportedCents();

        $overCapRejected = $expenseRequest->approvals->contains(
            fn ($a) => $a->reason === ExpenseRequestApprovalReason::OverCapExtension
                && $a->status === ApprovalInstanceStatus::Rejected,
        );
        if ($overCapRejected && $approved > 0) {
            // Se negó la ampliación: solo se reconoce hasta lo aprobado.
            $reportedCents = min($reportedCents, $approved);
        } elseif (! $expenseRequest->is_reimbursement && $approved > 0 && $reportedCents > $expenseRequest->coveredReportedCents()) {
            // Excedente sin aprobar: no se liquida.
            return null;
        } else {
            // Excedente aprobado o dentro de la tolerancia: se aparta en el presupuesto.
            $this->budgetLedger->recordCommitForApprovalReasonIfApplicable(
                $expenseRequest,
                ExpenseRequestApprovalReason::OverCapExtension,
            );
        }

        $basisCents = (int) $expenseRequest->payments->sum('amount_cents');
        $differenceCents = $basisCents - $reportedCents;

        $initialSettlementStatus = match (true) {
            $differenceCents === 0 => SettlementStatus::Closed,
            $differenceCents > 0 => SettlementStatus::PendingUserReturn,
            default => SettlementStatus::PendingCompanyPayment,
        };

        $expenseRequest->update([
            'status' => $differenceCents === 0
                ? ExpenseRequestStatus::Closed
                : ExpenseRequestStatus::SettlementPending,
        ]);

        $settlement = Settlement::query()->create([
            'expense_request_id' => $expenseRequest->id,
            'status' => $initialSettlementStatus,
            'basis_amount_cents' => $basisCents,
            'reported_amount_cents' => $reportedCents,
            'difference_cents' => $differenceCents,
        ]);

        DocumentEvent::query()->create([
            'subject_type' => $expenseRequest->getMorphClass(),
            'subject_id' => $expenseRequest->getKey(),
            'event_type' => DocumentEventType::ExpenseReportApproved,
            'actor_user_id' => $actor->id,
            'note' => '-',
            'metadata' => [
                'settlement_id' => $settlement->id,
                'difference_cents' => $differenceCents,
            ],
        ]);

        return $settlement;
    }
}
