<?php

namespace App\Services\VacationRequests;

use App\Enums\ApprovalPolicyDocumentType;
use App\Models\VacationRequest;
use App\Services\Approvals\ApprovalChainSnapshot;
use App\Services\Approvals\ApprovalChainValidator;
use App\Services\Approvals\ApprovalPolicyResolver;
use App\Services\Approvals\ApprovalStepGrouper;
use App\Services\Approvals\Exceptions\InvalidApprovalStateException;
use App\Services\Approvals\Exceptions\NoActiveApprovalPolicyException;

/**
 * Exposes “faltan N” como grupos de pasos pendientes respecto a la política activa (vacaciones).
 */
final class VacationRequestApprovalProgressResolver
{
    public function __construct(
        private readonly ApprovalPolicyResolver $resolver,
    ) {}

    /**
     * @return array{total_groups: int, remaining_groups: int, completed_groups: int}|null
     */
    public function snapshot(VacationRequest $vacationRequest): ?array
    {
        $vacationRequest->loadMissing(['approvals', 'user']);

        if ($vacationRequest->approvals->isEmpty()) {
            return null;
        }

        $approvals = $vacationRequest->approvals->sortBy('step_order')->values();
        $orderedSteps = ApprovalChainSnapshot::steps($approvals);

        if ($orderedSteps === null) {
            try {
                $policy = $this->resolver->resolve(
                    ApprovalPolicyDocumentType::VacationRequest,
                    $vacationRequest->user,
                );
                ApprovalChainValidator::assertApprovalsMatchPolicy($approvals, $policy);
            } catch (NoActiveApprovalPolicyException|InvalidApprovalStateException) {
                return null;
            }
            $orderedSteps = $policy->steps->sortBy('step_order')->values();
        }

        $groups = ApprovalStepGrouper::stepOrderGroups($orderedSteps);

        $total = count($groups);
        if ($total === 0) {
            return null;
        }

        $firstIncomplete = ApprovalStepGrouper::firstIncompleteGroupIndex($approvals, $groups);
        $remaining = $firstIncomplete === null ? 0 : $total - $firstIncomplete;
        $completed = $total - $remaining;

        return [
            'total_groups' => $total,
            'remaining_groups' => $remaining,
            'completed_groups' => $completed,
        ];
    }
}
