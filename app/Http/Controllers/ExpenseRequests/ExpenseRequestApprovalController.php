<?php

namespace App\Http\Controllers\ExpenseRequests;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExpenseRequests\ApproveExpenseRequestApprovalRequest;
use App\Http\Requests\ExpenseRequests\RejectExpenseRequestApprovalRequest;
use App\Models\ExpenseRequest;
use App\Models\ExpenseRequestApproval;
use App\Services\Approvals\Exceptions\InvalidApprovalStateException;
use App\Services\Approvals\Exceptions\NoActiveApprovalPolicyException;
use App\Services\Approvals\ExpenseRequestApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseRequestApprovalController extends Controller
{


    public function approve(
        ApproveExpenseRequestApprovalRequest $request,
        ExpenseRequest $expenseRequest,
        ExpenseRequestApproval $approval,
        ExpenseRequestApprovalService $approvalService,
    ): RedirectResponse {
        try {
            $approvalService->approve($approval, $request->user());
        } catch (InvalidApprovalStateException $e) {
            return redirect()
                ->back()
                ->withErrors(['approval' => $e->getMessage()]);
        }

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Aprobación registrada.'));
    }

    public function reject(
        RejectExpenseRequestApprovalRequest $request,
        ExpenseRequest $expenseRequest,
        ExpenseRequestApproval $approval,
        ExpenseRequestApprovalService $approvalService,
    ): RedirectResponse {
        try {
            $approvalService->reject($approval, $request->user(), $request->string('note')->toString());
        } catch (InvalidApprovalStateException $e) {
            return redirect()
                ->back()
                ->withErrors(['note' => $e->getMessage()]);
        }

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Solicitud rechazada.'));
    }

    public function rebuildWorkflow(
        Request $request,
        ExpenseRequest $expenseRequest,
        ExpenseRequestApprovalService $approvalService,
    ): RedirectResponse {
        $this->authorize('rebuildWorkflow', $expenseRequest);

        try {
            $approvalService->rebuildWorkflow($expenseRequest, $request->user());
        } catch (InvalidApprovalStateException $e) {
            return redirect()
                ->back()
                ->withErrors(['rebuild_workflow' => $e->getMessage()]);
        } catch (NoActiveApprovalPolicyException) {
            return redirect()
                ->back()
                ->withErrors(['rebuild_workflow' => __('No hay una política activa para reasignar la cadena.')]);
        }

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Cadena de aprobación rearmada con la política vigente.'));
    }
}
