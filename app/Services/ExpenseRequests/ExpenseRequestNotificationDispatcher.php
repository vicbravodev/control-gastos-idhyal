<?php

namespace App\Services\ExpenseRequests;

use App\Enums\ApprovalPolicyDocumentType;
use App\Enums\ExpenseRequestApprovalReason;
use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Models\ExpenseRequestApproval;
use App\Models\Payment;
use App\Models\Settlement;
use App\Models\User;
use App\Notifications\ExpenseRequests\CfdiSatAlertNotification;
use App\Notifications\ExpenseRequests\ExpenseReportApprovedNotification;
use App\Notifications\ExpenseRequests\ExpenseReportRejectedNotification;
use App\Notifications\ExpenseRequests\ExpenseReportSubmittedForReviewNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestApprovalProgressNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestCancelledNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestFullyApprovedNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestOverCapExtensionRequestedNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestOverCapExtensionResolvedNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestPaidNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestPendingPaymentNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestRejectedNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestSubmittedNotification;
use App\Notifications\ExpenseRequests\SettlementClosedNotification;
use App\Notifications\ExpenseRequests\SettlementLiquidatedNotification;
use App\Notifications\ExpenseRequests\SettlementPendingReminderNotification;
use App\Services\Approvals\ApprovalPolicyResolver;
use App\Services\Approvals\ApprovalStepGrouper;
use App\Services\Approvals\Exceptions\NoActiveApprovalPolicyException;
use App\Services\Approvals\ResolveApproversForStep;
use Illuminate\Support\Collection;

final class ExpenseRequestNotificationDispatcher
{
    public function __construct(
        private readonly ApprovalPolicyResolver $policyResolver,
        private readonly ExpenseRequestApprovalProgressResolver $progressResolver,
    ) {}

    public function notifyApproversOnSubmitted(ExpenseRequest $expenseRequest): void
    {
        $expenseRequest->loadMissing(['user', 'approvals']);

        try {
            $policy = $this->policyResolver->resolve(
                ApprovalPolicyDocumentType::ExpenseRequest,
                $expenseRequest->user,
            );
        } catch (NoActiveApprovalPolicyException) {
            return;
        }

        $orderedSteps = $policy->steps->sortBy('step_order')->values();
        $groups = ApprovalStepGrouper::stepOrderGroups($orderedSteps);
        if ($groups === []) {
            return;
        }

        $firstGroupOrders = $groups[0];
        $approvalsInFirstGroup = $expenseRequest->approvals
            ->filter(fn ($a) => in_array($a->step_order, $firstGroupOrders, true));

        $this->notifyApproversOf($expenseRequest, $approvalsInFirstGroup, ExpenseRequestApprovalReason::Initial);
    }

    public function notifyApproversOnOverCapRequested(ExpenseRequest $expenseRequest): void
    {
        $expenseRequest->loadMissing(['user', 'approvals']);

        try {
            $policy = $this->policyResolver->resolve(
                ApprovalPolicyDocumentType::ExpenseRequest,
                $expenseRequest->user,
            );
        } catch (NoActiveApprovalPolicyException) {
            return;
        }

        $orderedSteps = $policy->steps->sortBy('step_order')->values();
        $groups = ApprovalStepGrouper::stepOrderGroups($orderedSteps);
        if ($groups === []) {
            return;
        }

        $overCapApprovals = $expenseRequest->approvals
            ->filter(fn ($a) => ($a->reason ?? ExpenseRequestApprovalReason::Initial) === ExpenseRequestApprovalReason::OverCapExtension);
        if ($overCapApprovals->isEmpty()) {
            return;
        }

        $offset = (int) $overCapApprovals->min('step_order') - (int) ($orderedSteps->first()?->step_order ?? 0);
        $firstGroupVirtualOrders = $groups[0];

        $approvalsInFirstGroup = $overCapApprovals
            ->filter(fn ($a) => in_array($a->step_order - $offset, $firstGroupVirtualOrders, true));

        $this->notifyApproversOf($expenseRequest, $approvalsInFirstGroup, ExpenseRequestApprovalReason::OverCapExtension);
    }

    /**
     * Avisa a quienes deben aprobar los pasos dados (el siguiente grupo de la cadena).
     *
     * @param  iterable<ExpenseRequestApproval>  $approvals
     */
    public function notifyApproversOf(ExpenseRequest $expenseRequest, iterable $approvals, ExpenseRequestApprovalReason $reason): void
    {
        $approverResolver = app(ResolveApproversForStep::class);

        $approvers = collect();
        foreach ($approvals as $approval) {
            $approvers = $approvers->merge($approverResolver->resolveForApproval($approval));
        }

        $approvers = $approvers->unique('id')
            ->reject(fn (User $u): bool => $u->id === $expenseRequest->user_id)
            ->values();

        foreach ($approvers as $approver) {
            $approver->notify($reason === ExpenseRequestApprovalReason::OverCapExtension
                ? new ExpenseRequestOverCapExtensionRequestedNotification($expenseRequest)
                : new ExpenseRequestSubmittedNotification($expenseRequest));
        }
    }

    public function notifyPayersOnPendingPayment(ExpenseRequest $expenseRequest): void
    {
        $payers = $this->staffFor($expenseRequest, 'expense_request.record_payment')
            ->reject(fn (User $u): bool => $u->id === $expenseRequest->user_id)
            ->values();

        foreach ($payers as $payer) {
            $payer->notify(new ExpenseRequestPendingPaymentNotification($expenseRequest));
        }
    }

    public function notifyRequesterOnOverCapResolved(ExpenseRequest $expenseRequest, bool $approved, ?string $note = null): void
    {
        $expenseRequest->loadMissing('user');
        $expenseRequest->user?->notify(new ExpenseRequestOverCapExtensionResolvedNotification($expenseRequest, $approved, $note));
    }

    public function notifyRequesterAfterApproval(ExpenseRequest $expenseRequest, User $actor, bool $workflowComplete): void
    {
        $expenseRequest->loadMissing('user');
        $requester = $expenseRequest->user;
        if ($requester === null) {
            return;
        }

        if ($workflowComplete) {
            $requester->notify(new ExpenseRequestFullyApprovedNotification($expenseRequest, $actor));

            return;
        }

        $progress = $this->progressResolver->snapshot($expenseRequest);
        $requester->notify(new ExpenseRequestApprovalProgressNotification($expenseRequest, $actor, $progress));
    }

    public function notifyRequesterOnRejected(ExpenseRequest $expenseRequest, string $note): void
    {
        $expenseRequest->loadMissing('user');
        $requester = $expenseRequest->user;
        if ($requester === null) {
            return;
        }

        $requester->notify(new ExpenseRequestRejectedNotification($expenseRequest, $note));
    }

    public function notifyRequesterOnPaid(ExpenseRequest $expenseRequest, User $actor, Payment $payment): void
    {
        $expenseRequest->loadMissing('user');
        $requester = $expenseRequest->user;
        if ($requester === null) {
            return;
        }

        $requester->notify(new ExpenseRequestPaidNotification($expenseRequest, $payment));
    }

    public function notifyAccountingOnExpenseReportSubmitted(ExpenseRequest $expenseRequest): void
    {
        $reviewers = $this->staffFor($expenseRequest, 'expense_report.review')
            ->reject(fn (User $u): bool => $u->id === $expenseRequest->user_id)
            ->values();

        foreach ($reviewers as $reviewer) {
            $reviewer->notify(new ExpenseReportSubmittedForReviewNotification($expenseRequest));
        }
    }

    public function notifyAccountingOnSatAlert(ExpenseRequest $expenseRequest, ExpenseReport $report, string $reason): void
    {
        foreach ($this->staffFor($expenseRequest, 'expense_report.review') as $reviewer) {
            $reviewer->notify(new CfdiSatAlertNotification($expenseRequest, $report, $reason));
        }
    }

    /**
     * Quienes tienen el permiso y además pueden ver la solicitud: un contador de región
     * solo recibe lo de su región; sin región asignada, recibe todo.
     *
     * @return Collection<int, User>
     */
    private function staffFor(ExpenseRequest $expenseRequest, string $slug): Collection
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->whereHas('role.permissions', fn ($q) => $q->where('slug', $slug))
            ->get()
            ->filter(fn (User $u): bool => $u->can('view', $expenseRequest))
            ->values();
    }

    /**
     * Al cancelar: al solicitante (si no fue él), a quienes tenían que aprobarla ahora
     * y, si ya estaba por pagar, a quien paga. Nunca a quien canceló.
     *
     * @param  iterable<ExpenseRequestApproval>  $activeApprovals
     */
    public function notifyOnCancelled(ExpenseRequest $expenseRequest, User $actor, string $note, iterable $activeApprovals, bool $wasPendingPayment): void
    {
        $expenseRequest->loadMissing('user');
        $resolver = app(ResolveApproversForStep::class);

        $recipients = collect([$expenseRequest->user])->filter();
        foreach ($activeApprovals as $approval) {
            $recipients = $recipients->merge($resolver->resolveForApproval($approval));
        }
        if ($wasPendingPayment) {
            $recipients = $recipients->merge($this->staffFor($expenseRequest, 'expense_request.record_payment'));
        }

        $recipients->unique('id')
            ->reject(fn (User $u): bool => $u->id === $actor->id)
            ->each(fn (User $u) => $u->notify(new ExpenseRequestCancelledNotification($expenseRequest, $actor, $note)));
    }

    public function notifyRequesterOnExpenseReportApproved(ExpenseRequest $expenseRequest, Settlement $settlement): void
    {
        $expenseRequest->loadMissing('user');
        $requester = $expenseRequest->user;
        if ($requester === null) {
            return;
        }

        $requester->notify(new ExpenseReportApprovedNotification($expenseRequest, $settlement));
    }

    public function notifyRequesterOnExpenseReportRejected(ExpenseRequest $expenseRequest, string $note): void
    {
        $expenseRequest->loadMissing('user');
        $requester = $expenseRequest->user;
        if ($requester === null) {
            return;
        }

        $requester->notify(new ExpenseReportRejectedNotification($expenseRequest, $note));
    }

    public function notifyRequesterOnSettlementLiquidated(ExpenseRequest $expenseRequest, Settlement $settlement): void
    {
        $expenseRequest->loadMissing('user');
        $requester = $expenseRequest->user;
        if ($requester === null) {
            return;
        }

        $requester->notify(new SettlementLiquidatedNotification($expenseRequest, $settlement));
    }

    public function notifyRequesterOnSettlementClosed(ExpenseRequest $expenseRequest, Settlement $settlement): void
    {
        $expenseRequest->loadMissing('user');
        $requester = $expenseRequest->user;
        if ($requester === null) {
            return;
        }

        $requester->notify(new SettlementClosedNotification($expenseRequest, $settlement));
    }

    public function notifySettlementPendingReminders(ExpenseRequest $expenseRequest, Settlement $settlement): void
    {
        $expenseRequest->loadMissing('user');
        $requester = $expenseRequest->user;
        if ($requester !== null) {
            $requester->notify(new SettlementPendingReminderNotification($expenseRequest, $settlement));
        }

        $reviewers = $this->staffFor($expenseRequest, 'expense_request.record_settlement')
            ->reject(fn (User $u): bool => $u->id === $expenseRequest->user_id)
            ->values();

        foreach ($reviewers as $reviewer) {
            $reviewer->notify(new SettlementPendingReminderNotification($expenseRequest, $settlement));
        }
    }
}
