<?php

namespace App\Services\Approvals;

use App\Models\ApprovalPolicyStep;
use App\Models\ExpenseRequestApproval;
use App\Models\VacationRequestApproval;
use Illuminate\Support\Collection;

/**
 * La cadena de una solicitud tal como quedó al crearla. Así editar la política
 * no congela las solicitudes en curso.
 */
final class ApprovalChainSnapshot
{
    /**
     * Pasos reconstruidos desde las filas de aprobación, o null si alguna fila
     * es anterior al guardado de step_mode (entonces se usa la política vigente).
     *
     * @param  Collection<int, ExpenseRequestApproval|VacationRequestApproval>  $approvals
     * @return Collection<int, ApprovalPolicyStep>|null
     */
    public static function steps(Collection $approvals): ?Collection
    {
        if ($approvals->isEmpty() || $approvals->contains(fn ($a) => $a->step_mode === null)) {
            return null;
        }

        return $approvals->sortBy('step_order')->values()->map(function ($a): ApprovalPolicyStep {
            $step = new ApprovalPolicyStep;
            $step->step_order = $a->step_order;
            $step->approver_type = $a->approver_type;
            $step->approver_id = $a->approver_id;
            $step->step_mode = $a->step_mode;

            return $step;
        });
    }
}
