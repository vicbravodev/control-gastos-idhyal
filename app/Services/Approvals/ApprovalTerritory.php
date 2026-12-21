<?php

namespace App\Services\Approvals;

use App\Enums\ApprovalApproverType;
use App\Models\ExpenseRequestApproval;
use App\Models\User;
use App\Models\VacationRequestApproval;

/**
 * Hasta dónde llega un aprobador por rol, según el territorio de su usuario:
 * con estado, solo ese estado; con región, solo esa región; sin territorio
 * (oficina central: contabilidad, secretario general), todo el país.
 * Los pasos por departamento o por persona no se limitan.
 */
final class ApprovalTerritory
{
    public static function covers(User $approver, ExpenseRequestApproval|VacationRequestApproval $approval): bool
    {
        if ($approval->approver_type !== ApprovalApproverType::Role) {
            return true;
        }

        if ($approver->state_id === null && $approver->region_id === null) {
            return true;
        }

        $isExpense = $approval instanceof ExpenseRequestApproval;

        $document = $isExpense ? $approval->expenseRequest : $approval->vacationRequest;
        $requester = $document?->user;
        if ($requester === null) {
            return false;
        }

        // En gastos cuenta el estado al que se carga; si no hay, el del solicitante.
        $state = $isExpense && $document->state_id !== null ? $document->state : $requester->state;
        $stateId = $state?->id;
        $regionId = $state?->region_id ?? $requester->region_id;

        if ($approver->state_id !== null) {
            return $stateId !== null && (int) $stateId === (int) $approver->state_id;
        }

        return $regionId !== null && (int) $regionId === (int) $approver->region_id;
    }
}
