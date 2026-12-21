<?php

namespace App\Services\ExpenseRequests;

use App\Enums\ApprovalInstanceStatus;
use App\Enums\DocumentEventType;
use App\Enums\ExpenseRequestStatus;
use App\Models\DocumentEvent;
use App\Models\ExpenseRequest;
use App\Models\User;
use App\Services\Approvals\Exceptions\InvalidApprovalStateException;
use App\Services\Approvals\ExpenseRequestApprovalService;
use App\Services\Budgets\ExpenseRequestBudgetLedgerWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CancelExpenseRequest
{
    public function __construct(
        private readonly ExpenseRequestBudgetLedgerWriter $budgetLedger,
        private readonly ExpenseRequestApprovalService $approvals,
        private readonly ExpenseRequestNotificationDispatcher $notifications,
    ) {}

    public function cancel(ExpenseRequest $expenseRequest, User $actor, string $note): void
    {
        $note = trim($note);
        if ($note === '') {
            throw new InvalidApprovalStateException('A cancellation note is required.');
        }

        Gate::forUser($actor)->authorize('cancel', $expenseRequest);

        DB::transaction(function () use ($expenseRequest, $actor, $note): void {
            $locked = ExpenseRequest::query()
                ->whereKey($expenseRequest->getKey())
                ->lockForUpdate()
                ->with('approvals')
                ->firstOrFail();

            if (! in_array($locked->status, ExpenseRequestStatus::cancellable(), true) || $locked->payments()->exists()) {
                throw new InvalidApprovalStateException('This expense request cannot be cancelled in its current state.');
            }

            // A quiénes ya se les pidió aprobarla: hay que avisarles que ya no.
            $locked->loadMissing('user');
            $activeApprovals = $this->approvals->activePendingApprovals($locked);
            $wasPendingPayment = $locked->status === ExpenseRequestStatus::PendingPayment;

            foreach ($locked->approvals as $approval) {
                if ($approval->status === ApprovalInstanceStatus::Pending) {
                    $approval->update(['status' => ApprovalInstanceStatus::Skipped]);
                }
            }

            // Si ya estaba aprobada, libera lo apartado en el presupuesto.
            $this->budgetLedger->releaseCommits($locked);

            $locked->update([
                'status' => ExpenseRequestStatus::Cancelled,
            ]);

            DocumentEvent::query()->create([
                'subject_type' => $locked->getMorphClass(),
                'subject_id' => $locked->getKey(),
                'event_type' => DocumentEventType::Cancellation,
                'actor_user_id' => $actor->id,
                'note' => $note,
            ]);

            DB::afterCommit(fn () => $this->notifications->notifyOnCancelled($locked, $actor, $note, $activeApprovals, $wasPendingPayment));
        });
    }
}
