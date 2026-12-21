<?php

namespace App\Http\Controllers\ExpenseRequests;

use App\Enums\ExpenseRequestStatus;
use App\Enums\SettlementStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ExpenseRequests\CloseSettlementRequest;
use App\Http\Requests\ExpenseRequests\StoreSettlementLiquidationRequest;
use App\Models\ExpenseRequest;
use App\Models\Settlement;
use App\Services\Approvals\ApprovalTerritory;
use App\Services\Settlements\CloseSettlement;
use App\Services\Settlements\Exceptions\InvalidSettlementException;
use App\Services\Settlements\RecordSettlementLiquidation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseRequestSettlementController extends Controller
{

    public function storeLiquidation(
        StoreSettlementLiquidationRequest $request,
        ExpenseRequest $expenseRequest,
        RecordSettlementLiquidation $recordSettlementLiquidation,
    ): RedirectResponse {
        try {
            $recordSettlementLiquidation->record(
                $expenseRequest,
                $request->user(),
                $request->file('evidence'),
            );
        } catch (InvalidSettlementException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['settlement' => $e->getMessage()]);
        }

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Liquidación registrada. El solicitante fue notificado.'));
    }

    public function close(
        CloseSettlementRequest $request,
        ExpenseRequest $expenseRequest,
        CloseSettlement $closeSettlement,
    ): RedirectResponse {
        try {
            $closeSettlement->close(
                $expenseRequest,
                $request->user(),
                $request->filled('note') ? $request->string('note')->toString() : null,
            );
        } catch (InvalidSettlementException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['settlement' => $e->getMessage()]);
        }

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Balance cerrado. El ciclo de la solicitud quedó finalizado.'));
    }
}
