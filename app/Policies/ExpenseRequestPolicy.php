<?php

namespace App\Policies;

use App\Enums\ApprovalApproverType;
use App\Enums\ApprovalInstanceStatus;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestApprovalReason;
use App\Enums\ExpenseRequestStatus;
use App\Enums\SettlementStatus;
use App\Models\Attachment;
use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Models\ExpenseRequestApproval;
use App\Models\Payment;
use App\Models\Settlement;
use App\Models\User;
use App\Services\Approvals\ApprovalTerritory;
use App\Services\Approvals\CanUserActOnApproval;

class ExpenseRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ExpenseRequest $expenseRequest): bool
    {
        if ($user->id === $expenseRequest->user_id) {
            return true;
        }

        // Supervisión: solo dentro de su territorio (coordinadores); sin territorio, todo.
        if ($user->hasExpenseRequestOversight() && ApprovalTerritory::coversDocument($user, $expenseRequest)) {
            return true;
        }

        return $this->hasPendingApprovalForUser($user, $expenseRequest);
    }

    private function hasPendingApprovalForUser(User $user, ExpenseRequest $expenseRequest): bool
    {
        return $expenseRequest->approvals()
            ->where('status', ApprovalInstanceStatus::Pending)
            ->where(function ($query) use ($user): void {
                if ($user->role_id !== null) {
                    $query->orWhere(function ($q) use ($user): void {
                        $q->where('approver_type', ApprovalApproverType::Role->value)
                            ->where('approver_id', $user->role_id);
                    });
                }
                if ($user->department_id !== null) {
                    $query->orWhere(function ($q) use ($user): void {
                        $q->where('approver_type', ApprovalApproverType::Department->value)
                            ->where('approver_id', $user->department_id);
                    });
                }
                $query->orWhere(function ($q) use ($user): void {
                    $q->where('approver_type', ApprovalApproverType::User->value)
                        ->where('approver_id', $user->id);
                });
            })
            ->get()
            ->contains(fn ($approval): bool => ApprovalTerritory::covers($user, $approval));
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, ExpenseRequest $expenseRequest): bool
    {
        if ($user->id !== $expenseRequest->user_id) {
            return false;
        }

        return $expenseRequest->status === ExpenseRequestStatus::Submitted;
    }

    /**
     * Cancela el solicitante o contabilidad, solo antes del pago.
     */
    public function cancel(User $user, ExpenseRequest $expenseRequest): bool
    {
        if ($user->id !== $expenseRequest->user_id && ! $user->hasPermission('expense_request.review_accounting')) {
            return false;
        }

        return in_array($expenseRequest->status, ExpenseRequestStatus::cancellable(), true)
            && ! $expenseRequest->payments()->exists();
    }

    public function downloadSubmissionReceipt(User $user, ExpenseRequest $expenseRequest): bool
    {
        return $this->view($user, $expenseRequest);
    }

    public function addSubmissionAttachments(User $user, ExpenseRequest $expenseRequest): bool
    {
        if ($user->id !== $expenseRequest->user_id) {
            return false;
        }

        return $this->submissionAttachmentsWindowOpen($expenseRequest);
    }

    public function deleteSubmissionAttachment(User $user, ExpenseRequest $expenseRequest, Attachment $attachment): bool
    {
        if ($user->id !== $expenseRequest->user_id) {
            return false;
        }

        if (! $this->submissionAttachmentBelongsToExpenseRequest($expenseRequest, $attachment)) {
            return false;
        }

        return $this->submissionAttachmentsWindowOpen($expenseRequest);
    }

    public function downloadSubmissionAttachment(User $user, ExpenseRequest $expenseRequest, Attachment $attachment): bool
    {
        if (! $this->view($user, $expenseRequest)) {
            return false;
        }

        return $this->submissionAttachmentBelongsToExpenseRequest($expenseRequest, $attachment);
    }

    private function submissionAttachmentsWindowOpen(ExpenseRequest $expenseRequest): bool
    {
        return in_array($expenseRequest->status, [
            ExpenseRequestStatus::Submitted,
            ExpenseRequestStatus::ApprovalInProgress,
            ExpenseRequestStatus::PendingPayment,
        ], true);
    }

    private function submissionAttachmentBelongsToExpenseRequest(ExpenseRequest $expenseRequest, Attachment $attachment): bool
    {
        return $attachment->attachable_type === $expenseRequest->getMorphClass()
            && (int) $attachment->attachable_id === (int) $expenseRequest->getKey();
    }

    /**
     * Recibo PDF tras completar la cadena de aprobación (E3 / aprobación final).
     */
    public function downloadFinalApprovalReceipt(User $user, ExpenseRequest $expenseRequest): bool
    {
        if (! $this->view($user, $expenseRequest)) {
            return false;
        }

        return $this->hasCompletedExpenseApprovalChain($expenseRequest);
    }

    private function hasCompletedExpenseApprovalChain(ExpenseRequest $expenseRequest): bool
    {
        return in_array($expenseRequest->status, [
            ExpenseRequestStatus::Approved,
            ExpenseRequestStatus::PendingPayment,
            ExpenseRequestStatus::Paid,
            ExpenseRequestStatus::AwaitingExpenseReport,
            ExpenseRequestStatus::ExpenseReportInReview,
            ExpenseRequestStatus::ExpenseReportRejected,
            ExpenseRequestStatus::ExpenseReportApproved,
            ExpenseRequestStatus::SettlementPending,
            ExpenseRequestStatus::Closed,
        ], true);
    }

    public function downloadPaymentReceipt(User $user, ExpenseRequest $expenseRequest): bool
    {
        if (! $expenseRequest->payments()->exists()) {
            return false;
        }

        return $this->view($user, $expenseRequest);
    }

    public function downloadSettlementLiquidationReceipt(User $user, ExpenseRequest $expenseRequest): bool
    {
        $expenseRequest->loadMissing('settlement');
        $settlement = $expenseRequest->settlement;
        if ($settlement === null || ! $settlement->attachments()->exists()) {
            return false;
        }

        return $this->view($user, $expenseRequest);
    }

    public function downloadSettlementLiquidationEvidence(User $user, ExpenseRequest $expenseRequest, Attachment $attachment): bool
    {
        if (! $this->view($user, $expenseRequest)) {
            return false;
        }

        if ($attachment->attachable_type !== (new Settlement)->getMorphClass()) {
            return false;
        }

        $expenseRequest->loadMissing('settlement');
        $linkedSettlement = $expenseRequest->settlement;

        return $linkedSettlement !== null
            && (int) $attachment->attachable_id === (int) $linkedSettlement->getKey();
    }

    /**
     * Authorized when the attachment belongs to a payment of this expense request and the user passes {@see view}
     * (solicitante, roles con oversight como contabilidad, o aprobador con paso pendiente).
     */
    public function downloadPaymentEvidence(User $user, ExpenseRequest $expenseRequest, Attachment $attachment): bool
    {
        if ($attachment->attachable_type !== (new Payment)->getMorphClass()) {
            return false;
        }

        $paymentBelongs = Payment::query()
            ->where('expense_request_id', $expenseRequest->getKey())
            ->whereKey($attachment->attachable_id)
            ->exists();

        if (! $paymentBelongs) {
            return false;
        }

        return $this->view($user, $expenseRequest);
    }

    /**
     * PDF/XML uploaded as expense report verification (comprobación), once shared beyond draft.
     */
    public function downloadExpenseReportVerificationAttachment(User $user, ExpenseRequest $expenseRequest, Attachment $attachment): bool
    {
        if (! $this->view($user, $expenseRequest)) {
            return false;
        }

        if ($attachment->attachable_type !== (new ExpenseReport)->getMorphClass()) {
            return false;
        }

        if (! $this->attachmentLooksLikeExpenseReportVerificationFile($attachment)) {
            return false;
        }

        $expenseRequest->loadMissing('expenseReports');
        $report = $expenseRequest->expenseReports->firstWhere('id', (int) $attachment->attachable_id);

        if ($report === null) {
            return false;
        }

        return $this->allowsExpenseReportVerificationFileAccess($user, $expenseRequest, $report);
    }

    /**
     * Acuse PDF when the report is en revisión contable o aprobada (Q5).
     */
    public function downloadExpenseReportVerificationReceipt(User $user, ExpenseRequest $expenseRequest): bool
    {
        if (! $this->view($user, $expenseRequest)) {
            return false;
        }

        $expenseRequest->loadMissing('expenseReports');
        $hasReviewable = $expenseRequest->expenseReports->contains(
            fn (ExpenseReport $r) => in_array($r->status, [
                ExpenseReportStatus::AccountingReview,
                ExpenseReportStatus::Approved,
            ], true),
        );

        return $hasReviewable;
    }

    private function allowsExpenseReportVerificationFileAccess(User $user, ExpenseRequest $expenseRequest, ExpenseReport $report): bool
    {
        return match ($report->status) {
            ExpenseReportStatus::AccountingReview,
            ExpenseReportStatus::Approved,
            ExpenseReportStatus::Rejected => true,
            default => false,
        };
    }

    private function attachmentLooksLikeExpenseReportVerificationFile(Attachment $attachment): bool
    {
        $mime = strtolower((string) $attachment->mime_type);
        $name = strtolower((string) $attachment->original_filename);

        $isPdf = str_contains($mime, 'pdf') || str_starts_with($mime, 'image/') || preg_match('/\.(pdf|jpe?g|png)$/', $name) === 1;
        $isXml = str_contains($mime, 'xml') || str_ends_with($name, '.xml');

        return $isPdf || $isXml;
    }

    public function recordPayment(User $user, ExpenseRequest $expenseRequest): bool
    {
        // Nadie paga, valida ni liquida su propia solicitud.
        if ($user->id === $expenseRequest->user_id) {
            return false;
        }

        if (! $user->can('create', Payment::class)) {
            return false;
        }

        if (! $this->view($user, $expenseRequest)) {
            return false;
        }

        return $expenseRequest->status === ExpenseRequestStatus::PendingPayment
            && ! $expenseRequest->payments()->exists();
    }

    public function submitExpenseReport(User $user, ExpenseRequest $expenseRequest): bool
    {
        if ($user->id !== $expenseRequest->user_id) {
            return false;
        }

        return in_array($expenseRequest->status, [
            ExpenseRequestStatus::AwaitingExpenseReport,
            ExpenseRequestStatus::ExpenseReportRejected,
        ], true);
    }

    public function reviewExpenseReport(User $user, ExpenseRequest $expenseRequest): bool
    {
        // Nadie paga, valida ni liquida su propia solicitud.
        if ($user->id === $expenseRequest->user_id) {
            return false;
        }

        if (! $user->hasPermission('expense_report.review')) {
            return false;
        }

        if (! $this->view($user, $expenseRequest)) {
            return false;
        }

        $expenseRequest->loadMissing('expenseReports');
        $hasReviewable = $expenseRequest->expenseReports->contains(
            fn (ExpenseReport $r) => $r->status === ExpenseReportStatus::AccountingReview,
        );

        return $hasReviewable && $expenseRequest->status === ExpenseRequestStatus::ExpenseReportInReview;
    }

    public function recordSettlementLiquidation(User $user, ExpenseRequest $expenseRequest): bool
    {
        // Nadie paga, valida ni liquida su propia solicitud.
        if ($user->id === $expenseRequest->user_id) {
            return false;
        }

        if (! $user->hasPermission('expense_request.record_settlement')) {
            return false;
        }

        if (! $this->view($user, $expenseRequest)) {
            return false;
        }

        if ($expenseRequest->status !== ExpenseRequestStatus::SettlementPending) {
            return false;
        }

        $expenseRequest->loadMissing('settlement');
        $settlement = $expenseRequest->settlement;

        return $settlement !== null
            && in_array($settlement->status, [
                SettlementStatus::PendingUserReturn,
                SettlementStatus::PendingCompanyPayment,
            ], true);
    }

    public function closeSettlement(User $user, ExpenseRequest $expenseRequest): bool
    {
        // Nadie paga, valida ni liquida su propia solicitud.
        if ($user->id === $expenseRequest->user_id) {
            return false;
        }

        if (! $user->hasPermission('expense_request.close_settlement')) {
            return false;
        }

        if (! $this->view($user, $expenseRequest)) {
            return false;
        }

        if ($expenseRequest->status !== ExpenseRequestStatus::SettlementPending) {
            return false;
        }

        $expenseRequest->loadMissing('settlement');
        $settlement = $expenseRequest->settlement;

        return $settlement !== null
            && $settlement->status === SettlementStatus::Settled;
    }

    public function delete(User $user, ExpenseRequest $expenseRequest): bool
    {
        return false;
    }

    public function restore(User $user, ExpenseRequest $expenseRequest): bool
    {
        return false;
    }

    public function forceDelete(User $user, ExpenseRequest $expenseRequest): bool
    {
        return false;
    }

    public function rebuildWorkflow(User $user, ExpenseRequest $expenseRequest): bool
    {
        if (! $user->hasPermission(User::PERMISSION_BYPASS_ALL)) {
            return false;
        }

        return $expenseRequest->status === ExpenseRequestStatus::ApprovalInProgress;
    }

    public function approveApproval(User $user, ExpenseRequestApproval $approval): bool
    {
        return $this->allowsActingOnPendingApproval($user, $approval);
    }

    public function rejectApproval(User $user, ExpenseRequestApproval $approval): bool
    {
        return $this->allowsActingOnPendingApproval($user, $approval);
    }

    private function allowsActingOnPendingApproval(User $user, ExpenseRequestApproval $approval): bool
    {
        $expenseRequest = $approval->expenseRequest;
        $reason = $approval->reason ?? ExpenseRequestApprovalReason::Initial;

        if ($reason === ExpenseRequestApprovalReason::Initial
            && $expenseRequest->status !== ExpenseRequestStatus::ApprovalInProgress) {
            return false;
        }

        if ($approval->status !== ApprovalInstanceStatus::Pending) {
            return false;
        }

        return app(CanUserActOnApproval::class)->check($user, $approval);
    }
}
