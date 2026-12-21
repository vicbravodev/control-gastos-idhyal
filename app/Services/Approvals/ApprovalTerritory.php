<?php

namespace App\Services\Approvals;

use App\Enums\ApprovalApproverType;
use App\Models\ExpenseRequest;
use App\Models\ExpenseRequestApproval;
use App\Models\State;
use App\Models\User;
use App\Models\VacationRequest;
use App\Models\VacationRequestApproval;
use Illuminate\Database\Eloquent\Builder;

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

        $document = $approval instanceof ExpenseRequestApproval ? $approval->expenseRequest : $approval->vacationRequest;

        return $document !== null && self::coversDocument($approver, $document);
    }

    /**
     * Si el documento cae en el territorio del usuario (sin territorio: todo el país).
     */
    public static function coversDocument(User $user, ExpenseRequest|VacationRequest $document): bool
    {
        if ($user->state_id === null && $user->region_id === null) {
            return true;
        }

        $requester = $document->user;
        if ($requester === null) {
            return false;
        }

        // En gastos cuenta el estado al que se carga; si no hay, el del solicitante.
        $state = $document instanceof ExpenseRequest && $document->state_id !== null ? $document->state : $requester->state;
        $stateId = $state?->id;
        $regionId = $state?->region_id ?? $requester->region_id;

        if ($user->state_id !== null) {
            return $stateId !== null && (int) $stateId === (int) $user->state_id;
        }

        return $regionId !== null && (int) $regionId === (int) $user->region_id;
    }

    /**
     * Lo mismo que {@see coversDocument} como filtro de consulta de solicitudes de gasto.
     *
     * @param  Builder<ExpenseRequest>  $query
     */
    public static function scopeExpenseRequests(Builder $query, User $user): void
    {
        if ($user->state_id === null && $user->region_id === null) {
            return;
        }

        $stateIds = $user->state_id !== null
            ? [$user->state_id]
            : State::query()->where('region_id', $user->region_id)->pluck('id')->all();

        $query->where(function (Builder $q) use ($stateIds, $user): void {
            $q->whereIn('state_id', $stateIds)
                ->orWhere(function (Builder $q) use ($stateIds, $user): void {
                    $q->whereNull('state_id')->whereHas('user', function (Builder $u) use ($stateIds, $user): void {
                        $u->whereIn('state_id', $stateIds);
                        if ($user->state_id === null) {
                            $u->orWhere(fn (Builder $w) => $w->whereNull('state_id')->where('region_id', $user->region_id));
                        }
                    });
                });
        });
    }
}
