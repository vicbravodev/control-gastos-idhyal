<?php

namespace App\Services\Approvals;

use App\Enums\ApprovalApproverType;
use App\Enums\ApprovalGroupCombinator;
use App\Enums\ApprovalInstanceStatus;
use App\Enums\ApprovalPolicyDocumentType;
use App\Enums\DocumentEventType;
use App\Enums\ExpenseRequestApprovalReason;
use App\Enums\ExpenseRequestStatus;
use App\Models\ApprovalPolicyStep;
use App\Models\DocumentEvent;
use App\Models\ExpenseRequest;
use App\Models\ExpenseRequestApproval;
use App\Models\User;
use App\Services\Approvals\Exceptions\InvalidApprovalStateException;
use App\Services\Approvals\Exceptions\NoActiveApprovalPolicyException;
use App\Services\Budgets\ExpenseRequestBudgetLedgerWriter;
use App\Services\ExpenseReports\ExpenseRequestSettler;
use App\Services\ExpenseRequests\ExpenseRequestNotificationDispatcher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ExpenseRequestApprovalService
{
    public function __construct(
        private readonly ApprovalPolicyResolver $resolver,
        private readonly ExpenseRequestNotificationDispatcher $notifications,
        private readonly ExpenseRequestBudgetLedgerWriter $budgetLedger,
        private readonly ExpenseRequestSettler $settler,
    ) {}

    public function startWorkflow(ExpenseRequest $expenseRequest): void
    {
        DB::transaction(function () use ($expenseRequest): void {
            $expenseRequest->refresh();
            if ($expenseRequest->status !== ExpenseRequestStatus::Submitted) {
                throw new InvalidApprovalStateException('Expense request must be submitted to start approvals.');
            }
            if ($expenseRequest->approvals()->exists()) {
                throw new InvalidApprovalStateException('Approval workflow was already started.');
            }

            $requester = $expenseRequest->user;
            $policy = $this->resolver->resolve(ApprovalPolicyDocumentType::ExpenseRequest, $requester);

            foreach ($policy->steps->sortBy('step_order')->filter(fn ($s) => $s->appliesToAmount((int) $expenseRequest->requested_amount_cents)) as $step) {
                ExpenseRequestApproval::query()->create([
                    'expense_request_id' => $expenseRequest->id,
                    'step_order' => $step->step_order,
                    'approver_type' => $step->approver_type,
                    'approver_id' => $step->approver_id,
                    'step_mode' => $step->step_mode,
                    'reason' => ExpenseRequestApprovalReason::Initial,
                    'status' => ApprovalInstanceStatus::Pending,
                ]);
            }

            $expenseRequest->update([
                'status' => ExpenseRequestStatus::ApprovalInProgress,
            ]);
        });
    }

    public function approve(ExpenseRequestApproval $approval, User $actor): void
    {
        Gate::forUser($actor)->authorize('approve', $approval);

        DB::transaction(function () use ($approval, $actor): void {
            $approval->refresh();
            $expenseRequest = $approval->expenseRequest()->lockForUpdate()->firstOrFail();
            $expenseRequest->load(['approvals', 'user']);

            $reason = $approval->reason ?? ExpenseRequestApprovalReason::Initial;

            // Initial approval requires request in ApprovalInProgress status.
            // Over-cap extension is independent of the request's lifecycle status.
            if ($reason === ExpenseRequestApprovalReason::Initial
                && $expenseRequest->status !== ExpenseRequestStatus::ApprovalInProgress) {
                throw new InvalidApprovalStateException('Expense request is not awaiting approvals.');
            }
            if ($approval->status !== ApprovalInstanceStatus::Pending) {
                throw new InvalidApprovalStateException('This approval step is not pending.');
            }

            // Filter approvals to this reason so we can support multiple chains on one request.
            $approvals = $expenseRequest->approvals
                ->filter(fn (ExpenseRequestApproval $a) => ($a->reason ?? ExpenseRequestApprovalReason::Initial) === $reason)
                ->sortBy('step_order')
                ->values();

            [$orderedSteps, $orderOffset, $virtualApprovals] = $this->chainFor($expenseRequest, $approvals);

            $groups = ApprovalStepGrouper::stepOrderGroups($orderedSteps);
            $activeIndex = ApprovalStepGrouper::firstIncompleteGroupIndex($virtualApprovals, $groups, $orderedSteps);
            if ($activeIndex === null) {
                throw new InvalidApprovalStateException('Approval chain is already complete.');
            }

            $activeOrders = $groups[$activeIndex];
            $approvalVirtualOrder = $approval->step_order - $orderOffset;
            if (! in_array($approvalVirtualOrder, $activeOrders, true)) {
                throw new InvalidApprovalStateException('This approval step is not active yet.');
            }

            $approval->update([
                'status' => ApprovalInstanceStatus::Approved,
                'approver_user_id' => $actor->id,
                'acted_at' => now(),
            ]);

            // Only skip peers in AnyOf groups (one approval satisfies the group).
            // In AllOf groups every step must independently be approved.
            $combinator = ApprovalStepGrouper::groupCombinator($orderedSteps, $activeOrders);
            if ($combinator === ApprovalGroupCombinator::AnyOf) {
                foreach ($approvals as $peer) {
                    if ($peer->id === $approval->id) {
                        continue;
                    }
                    $peerVirtualOrder = $peer->step_order - $orderOffset;
                    if (in_array($peerVirtualOrder, $activeOrders, true) && $peer->status === ApprovalInstanceStatus::Pending) {
                        $peer->update(['status' => ApprovalInstanceStatus::Skipped]);
                    }
                }
            }

            $expenseRequest->refresh();
            $expenseRequest->load('approvals');
            $refreshedApprovals = $expenseRequest->approvals
                ->filter(fn (ExpenseRequestApproval $a) => ($a->reason ?? ExpenseRequestApprovalReason::Initial) === $reason)
                ->sortBy('step_order')
                ->values();
            $refreshedVirtual = $refreshedApprovals->map(fn (ExpenseRequestApproval $a) => $this->virtualizeApproval($a, $orderOffset));

            $allDone = ApprovalStepGrouper::firstIncompleteGroupIndex($refreshedVirtual, $groups, $orderedSteps) === null;

            if ($allDone && $reason === ExpenseRequestApprovalReason::Initial) {
                $expenseRequest->update([
                    'status' => ExpenseRequestStatus::PendingPayment,
                    'approved_amount_cents' => $expenseRequest->approved_amount_cents ?? $expenseRequest->requested_amount_cents,
                ]);
                $expenseRequest->refresh();

                DocumentEvent::query()->create([
                    'subject_type' => $expenseRequest->getMorphClass(),
                    'subject_id' => $expenseRequest->getKey(),
                    'event_type' => DocumentEventType::ExpenseRequestChainApproved,
                    'actor_user_id' => $actor->id,
                    'note' => '-',
                    'metadata' => [
                        'approved_amount_cents' => $expenseRequest->approved_amount_cents,
                    ],
                ]);

                $this->budgetLedger->recordCommitIfApplicable($expenseRequest);
            } elseif ($allDone && $reason === ExpenseRequestApprovalReason::OverCapExtension) {
                $expenseRequest->update([
                    'over_cap_approved_cents' => max(0, $expenseRequest->recognizedReportedCents() - (int) $expenseRequest->approved_amount_cents),
                ]);
                $this->budgetLedger->recordCommitForApprovalReasonIfApplicable($expenseRequest, $reason);
                $this->settler->settleIfReady($expenseRequest, $actor);
            }

            // Pasos del siguiente grupo, solo si este grupo quedó completo (en AllOf puede seguir abierto).
            $nextGroupApprovalIds = [];
            if (! $allDone) {
                $nextIndex = ApprovalStepGrouper::firstIncompleteGroupIndex($refreshedVirtual, $groups, $orderedSteps);
                if ($nextIndex !== null && $nextIndex !== $activeIndex) {
                    $nextGroupApprovalIds = $refreshedApprovals
                        ->filter(fn (ExpenseRequestApproval $a): bool => $a->status === ApprovalInstanceStatus::Pending
                            && in_array($a->step_order - $orderOffset, $groups[$nextIndex], true))
                        ->pluck('id')
                        ->all();
                }
            }

            $notifications = $this->notifications;
            DB::afterCommit(function () use ($expenseRequest, $actor, $allDone, $notifications, $reason, $nextGroupApprovalIds): void {
                $fresh = $expenseRequest->fresh(['user', 'approvals']);
                if ($fresh === null) {
                    return;
                }

                if ($nextGroupApprovalIds !== []) {
                    $notifications->notifyApproversOf(
                        $fresh,
                        $fresh->approvals->whereIn('id', $nextGroupApprovalIds),
                        $reason,
                    );
                }

                if ($reason === ExpenseRequestApprovalReason::Initial) {
                    $notifications->notifyRequesterAfterApproval($fresh, $actor, $allDone);
                    if ($allDone) {
                        $notifications->notifyPayersOnPendingPayment($fresh);
                    }
                } elseif ($allDone) {
                    $notifications->notifyRequesterOnOverCapResolved($fresh, true);
                }
            });
        });
    }

    /**
     * Discards any pending initial-chain approvals and rebuilds them against the
     * currently-active approval policy. Use when a policy change leaves an
     * in-flight request with a chain that no longer matches.
     *
     * @throws InvalidApprovalStateException
     * @throws NoActiveApprovalPolicyException
     */
    public function rebuildWorkflow(ExpenseRequest $expenseRequest, User $actor): void
    {
        DB::transaction(function () use ($expenseRequest, $actor): void {
            $expenseRequest->refresh();
            $expenseRequest->load('approvals');

            if ($expenseRequest->status !== ExpenseRequestStatus::ApprovalInProgress) {
                throw new InvalidApprovalStateException('Only requests in approval can have their chain rebuilt.');
            }

            $requester = $expenseRequest->user;
            $policy = $this->resolver->resolve(ApprovalPolicyDocumentType::ExpenseRequest, $requester);

            $expenseRequest->approvals()
                ->where('reason', ExpenseRequestApprovalReason::Initial)
                ->delete();

            foreach ($policy->steps->sortBy('step_order')->filter(fn ($s) => $s->appliesToAmount((int) $expenseRequest->requested_amount_cents)) as $step) {
                ExpenseRequestApproval::query()->create([
                    'expense_request_id' => $expenseRequest->id,
                    'step_order' => $step->step_order,
                    'approver_type' => $step->approver_type,
                    'approver_id' => $step->approver_id,
                    'step_mode' => $step->step_mode,
                    'reason' => ExpenseRequestApprovalReason::Initial,
                    'status' => ApprovalInstanceStatus::Pending,
                ]);
            }

            DocumentEvent::query()->create([
                'subject_type' => $expenseRequest->getMorphClass(),
                'subject_id' => $expenseRequest->getKey(),
                'event_type' => DocumentEventType::ExpenseRequestApprovalChainRebuilt,
                'actor_user_id' => $actor->id,
                'note' => 'Cadena de aprobación rearmada con la política vigente.',
                'metadata' => [
                    'approval_policy_id' => $policy->id,
                ],
            ]);
        });

        $notifications = $this->notifications;
        DB::afterCommit(function () use ($expenseRequest, $notifications): void {
            $fresh = $expenseRequest->fresh(['user', 'approvals']);
            if ($fresh !== null) {
                $notifications->notifyApproversOnSubmitted($fresh);
            }
        });
    }

    /**
     * @return bool si se creó la ampliación
     */
    public function requestOverCapExtension(ExpenseRequest $expenseRequest): bool
    {
        $created = DB::transaction(function () use ($expenseRequest): bool {
            $expenseRequest->refresh();
            $expenseRequest->load('approvals');

            $existing = $expenseRequest->approvals
                ->first(fn (ExpenseRequestApproval $a) => ($a->reason ?? ExpenseRequestApprovalReason::Initial) === ExpenseRequestApprovalReason::OverCapExtension);
            if ($existing !== null) {
                return false;
            }

            $requester = $expenseRequest->user;
            try {
                $policy = $this->resolver->resolve(ApprovalPolicyDocumentType::ExpenseRequest, $requester);
            } catch (NoActiveApprovalPolicyException) {
                return false;
            }

            $maxStepOrder = (int) ($expenseRequest->approvals->max('step_order') ?? 0);

            foreach ($policy->steps->sortBy('step_order')->values() as $idx => $step) {
                ExpenseRequestApproval::query()->create([
                    'expense_request_id' => $expenseRequest->id,
                    'step_order' => $maxStepOrder + $idx + 1,
                    'approver_type' => $step->approver_type,
                    'approver_id' => $step->approver_id,
                    'step_mode' => $step->step_mode,
                    'reason' => ExpenseRequestApprovalReason::OverCapExtension,
                    'status' => ApprovalInstanceStatus::Pending,
                ]);
            }

            return true;
        });

        if (! $created) {
            return false;
        }

        $notifications = $this->notifications;
        DB::afterCommit(function () use ($expenseRequest, $notifications): void {
            $fresh = $expenseRequest->fresh(['user', 'approvals']);
            if ($fresh !== null) {
                $notifications->notifyApproversOnOverCapRequested($fresh);
            }
        });

        return true;
    }

    /**
     * Pasos de aprobación que le tocan a esta persona ahora: paso activo y con permiso para decidir.
     *
     * @return Collection<int, ExpenseRequestApproval>
     */
    public function pendingFor(User $user): Collection
    {
        $candidates = ExpenseRequestApproval::query()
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
            ->whereHas('expenseRequest', fn ($q) => $q->whereIn('status', [
                ExpenseRequestStatus::ApprovalInProgress,
                ExpenseRequestStatus::AwaitingExpenseReport,
                ExpenseRequestStatus::ExpenseReportInReview,
            ]))
            ->with(['expenseRequest.user', 'expenseRequest.expenseConcept', 'expenseRequest.state.region', 'expenseRequest.user.state.region', 'approver'])
            ->orderByDesc('id')
            ->get();

        return $candidates
            ->filter(fn (ExpenseRequestApproval $approval) => $this->isPendingStepActive($approval) && $user->can('approve', $approval))
            ->values();
    }

    /**
     * Whether this approval row is in the current active group (same rule as approve/reject).
     */
    public function isPendingStepActive(ExpenseRequestApproval $approval): bool
    {
        $approval->loadMissing(['expenseRequest.approvals', 'expenseRequest.user']);
        $expenseRequest = $approval->expenseRequest;

        $reason = $approval->reason ?? ExpenseRequestApprovalReason::Initial;

        if ($reason === ExpenseRequestApprovalReason::Initial
            && $expenseRequest->status !== ExpenseRequestStatus::ApprovalInProgress) {
            return false;
        }

        if ($approval->status !== ApprovalInstanceStatus::Pending) {
            return false;
        }

        try {
            $approvals = $expenseRequest->approvals
                ->filter(fn (ExpenseRequestApproval $a) => ($a->reason ?? ExpenseRequestApprovalReason::Initial) === $reason)
                ->sortBy('step_order')
                ->values();
            [$orderedSteps, $orderOffset, $virtualApprovals] = $this->chainFor($expenseRequest, $approvals);
            $groups = ApprovalStepGrouper::stepOrderGroups($orderedSteps);
            $activeIndex = ApprovalStepGrouper::firstIncompleteGroupIndex($virtualApprovals, $groups, $orderedSteps);
            if ($activeIndex === null) {
                return false;
            }
            $activeOrders = $groups[$activeIndex];

            return in_array($approval->step_order - $orderOffset, $activeOrders, true);
        } catch (InvalidApprovalStateException|NoActiveApprovalPolicyException) {
            return false;
        }
    }

    /**
     * Pasos, desfase de step_order y filas virtuales de una cadena. Usa la copia
     * guardada en las filas; las filas viejas sin copia se validan contra la política vigente.
     *
     * @param  Collection<int, ExpenseRequestApproval>  $approvals
     * @return array{0: Collection<int, ApprovalPolicyStep>, 1: int, 2: Collection<int, ExpenseRequestApproval>}
     *
     * @throws InvalidApprovalStateException
     * @throws NoActiveApprovalPolicyException
     */
    /**
     * Pasos pendientes del grupo que hoy toca aprobar (a esos aprobadores ya se les avisó).
     *
     * @return Collection<int, ExpenseRequestApproval>
     */
    public function activePendingApprovals(ExpenseRequest $expenseRequest): Collection
    {
        $approvals = $expenseRequest->approvals
            ->filter(fn (ExpenseRequestApproval $a) => ($a->reason ?? ExpenseRequestApprovalReason::Initial) === ExpenseRequestApprovalReason::Initial)
            ->sortBy('step_order')
            ->values();
        if ($approvals->isEmpty()) {
            return collect();
        }

        try {
            [$orderedSteps, $orderOffset, $virtualApprovals] = $this->chainFor($expenseRequest, $approvals);
            $groups = ApprovalStepGrouper::stepOrderGroups($orderedSteps);
            $activeIndex = ApprovalStepGrouper::firstIncompleteGroupIndex($virtualApprovals, $groups, $orderedSteps);
        } catch (NoActiveApprovalPolicyException|InvalidApprovalStateException) {
            return collect();
        }
        if ($activeIndex === null) {
            return collect();
        }

        return $approvals
            ->filter(fn (ExpenseRequestApproval $a): bool => $a->status === ApprovalInstanceStatus::Pending
                && in_array($a->step_order - $orderOffset, $groups[$activeIndex], true))
            ->values();
    }

    private function chainFor(ExpenseRequest $expenseRequest, Collection $approvals): array
    {
        $snapshot = ApprovalChainSnapshot::steps($approvals);
        if ($snapshot !== null) {
            return [$snapshot, 0, $approvals];
        }

        $policy = $this->resolver->resolve(
            ApprovalPolicyDocumentType::ExpenseRequest,
            $expenseRequest->user,
        );
        $orderedSteps = $policy->steps->sortBy('step_order')->values();
        // For over-cap chains the persisted step_orders are offset from the policy.
        $orderOffset = (int) ($approvals->first()?->step_order ?? 0) - (int) ($orderedSteps->first()?->step_order ?? 0);
        $virtualApprovals = $approvals->map(fn (ExpenseRequestApproval $a) => $this->virtualizeApproval($a, $orderOffset));
        ApprovalChainValidator::assertApprovalsMatchPolicy($virtualApprovals, $policy);

        return [$orderedSteps, $orderOffset, $virtualApprovals];
    }

    private function virtualizeApproval(ExpenseRequestApproval $a, int $orderOffset): ExpenseRequestApproval
    {
        $clone = new ExpenseRequestApproval;
        $clone->setRawAttributes([
            'id' => $a->id,
            'expense_request_id' => $a->expense_request_id,
            'step_order' => $a->step_order - $orderOffset,
            'approver_type' => $a->approver_type->value,
            'approver_id' => $a->approver_id,
            'status' => $a->status->value,
        ], true);

        return $clone;
    }

    public function reject(ExpenseRequestApproval $approval, User $actor, string $note): void
    {
        $note = trim($note);
        if ($note === '') {
            throw new InvalidApprovalStateException('A rejection note is required.');
        }

        Gate::forUser($actor)->authorize('reject', $approval);

        DB::transaction(function () use ($approval, $actor, $note): void {
            $approval->refresh();
            $expenseRequest = $approval->expenseRequest()->lockForUpdate()->firstOrFail();
            $expenseRequest->load(['approvals', 'user']);

            $reason = $approval->reason ?? ExpenseRequestApprovalReason::Initial;

            if ($reason === ExpenseRequestApprovalReason::Initial
                && $expenseRequest->status !== ExpenseRequestStatus::ApprovalInProgress) {
                throw new InvalidApprovalStateException('Expense request is not awaiting approvals.');
            }
            if ($approval->status !== ApprovalInstanceStatus::Pending) {
                throw new InvalidApprovalStateException('This approval step is not pending.');
            }

            $approvals = $expenseRequest->approvals
                ->filter(fn (ExpenseRequestApproval $a) => ($a->reason ?? ExpenseRequestApprovalReason::Initial) === $reason)
                ->sortBy('step_order')
                ->values();
            [$orderedSteps, $orderOffset, $virtualApprovals] = $this->chainFor($expenseRequest, $approvals);

            $groups = ApprovalStepGrouper::stepOrderGroups($orderedSteps);
            $activeIndex = ApprovalStepGrouper::firstIncompleteGroupIndex($virtualApprovals, $groups, $orderedSteps);
            if ($activeIndex === null) {
                throw new InvalidApprovalStateException('Approval chain is already complete.');
            }

            $activeOrders = $groups[$activeIndex];
            if (! in_array($approval->step_order - $orderOffset, $activeOrders, true)) {
                throw new InvalidApprovalStateException('This approval step is not active yet.');
            }

            $approval->update([
                'status' => ApprovalInstanceStatus::Rejected,
                'approver_user_id' => $actor->id,
                'note' => $note,
                'acted_at' => now(),
            ]);

            if ($reason === ExpenseRequestApprovalReason::Initial) {
                $expenseRequest->update([
                    'status' => ExpenseRequestStatus::Rejected,
                ]);
            } else {
                // Ampliación negada: los pasos restantes ya no hacen falta.
                foreach ($approvals as $peer) {
                    if ($peer->id !== $approval->id && $peer->status === ApprovalInstanceStatus::Pending) {
                        $peer->update(['status' => ApprovalInstanceStatus::Skipped]);
                    }
                }
            }

            DocumentEvent::query()->create([
                'subject_type' => $expenseRequest->getMorphClass(),
                'subject_id' => $expenseRequest->getKey(),
                'event_type' => DocumentEventType::Rejection,
                'actor_user_id' => $actor->id,
                'note' => $note,
            ]);

            if ($reason === ExpenseRequestApprovalReason::OverCapExtension) {
                $this->settler->settleIfReady($expenseRequest, $actor);
            }

            $notifications = $this->notifications;
            DB::afterCommit(function () use ($expenseRequest, $note, $notifications, $reason): void {
                $fresh = $expenseRequest->fresh(['user']);
                if ($fresh === null) {
                    return;
                }

                if ($reason === ExpenseRequestApprovalReason::Initial) {
                    $notifications->notifyRequesterOnRejected($fresh, $note);
                } else {
                    $notifications->notifyRequesterOnOverCapResolved($fresh, false, $note);
                }
            });
        });
    }
}
