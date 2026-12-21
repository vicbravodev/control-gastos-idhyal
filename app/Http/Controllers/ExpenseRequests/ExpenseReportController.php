<?php

namespace App\Http\Controllers\ExpenseRequests;

use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ExpenseRequests\ApproveExpenseReportRequest;
use App\Http\Requests\ExpenseRequests\RejectExpenseReportRequest;
use App\Http\Requests\ExpenseRequests\SubmitExpenseReportRequest;
use App\Models\AppSetting;
use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Services\ExpenseReports\ApproveExpenseReport;
use App\Services\ExpenseReports\Exceptions\InvalidExpenseReportException;
use App\Services\ExpenseReports\FinishExpenseReporting;
use App\Services\ExpenseReports\RejectExpenseReport;
use App\Services\ExpenseReports\SubmitExpenseReportForReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseReportController extends Controller
{
    public function pendingReview(Request $request): Response
    {
        $this->authorize('viewAny', ExpenseReport::class);

        $reports = ExpenseReport::query()
            ->where('status', ExpenseReportStatus::AccountingReview)
            ->whereHas('expenseRequest', function ($q): void {
                $q->where('status', ExpenseRequestStatus::ExpenseReportInReview);
            })
            ->with(['expenseRequest.user', 'expenseRequest.expenseConcept'])
            ->when($request->query('search'), function ($q, $search): void {
                $q->whereHas('expenseRequest', function ($sub) use ($search): void {
                    $sub->where('folio', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('submitted_at')
            ->paginate(15)
            ->through(fn (ExpenseReport $r) => [
                'id' => $r->id,
                'reported_amount_cents' => $r->reported_amount_cents,
                'submitted_at' => $r->submitted_at?->toIso8601String(),
                'label' => $r->label,
                'expense_request' => [
                    'id' => $r->expenseRequest->id,
                    'folio' => $r->expenseRequest->folio,
                    'concept_label' => $r->expenseRequest->conceptLabel(),
                    'approved_amount_cents' => $r->expenseRequest->approved_amount_cents,
                    'created_at' => $r->expenseRequest->created_at?->toIso8601String(),
                    'user' => [
                        'id' => $r->expenseRequest->user->id,
                        'name' => $r->expenseRequest->user->name,
                    ],
                ],
            ]);

        return Inertia::render('expense-requests/expense-reports/pending-review', [
            'expenseReports' => $reports,
            'overCapTolerancePercent' => AppSetting::overCapTolerancePercent(),
            'canEditTolerance' => $request->user()->hasPermission('expense_request.review_accounting'),
            'filters' => [
                'search' => $request->query('search', ''),
            ],
        ]);
    }

    public function submit(
        SubmitExpenseReportRequest $request,
        ExpenseRequest $expenseRequest,
        SubmitExpenseReportForReview $submitReport,
        ?ExpenseReport $expenseReport = null,
    ): RedirectResponse {
        $report = $this->resolveReport($expenseRequest, $expenseReport);

        if ($report === null) {
            $report = $expenseRequest->expenseReports()
                ->where('status', ExpenseReportStatus::Rejected)
                ->orderByDesc('id')
                ->first();
        }

        try {
            $submitReport->submit(
                $expenseRequest,
                $request->user(),
                $request->integer('reported_amount_cents'),
                $request->file('pdf'),
                $request->file('xml'),
                $request->documentType(),
                $report,
                $request->filled('label') ? $request->string('label')->toString() : null,
            );
        } catch (InvalidExpenseReportException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['expense_report' => $e->getMessage()]);
        }

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Factura cargada. Cuando tengas todas, envíalas a contabilidad.'));
    }

    public function finish(
        Request $request,
        ExpenseRequest $expenseRequest,
        FinishExpenseReporting $finisher,
    ): RedirectResponse {
        $this->authorize('submitExpenseReport', $expenseRequest);

        try {
            $finisher->finish($expenseRequest, $request->user());
        } catch (InvalidExpenseReportException $e) {
            return redirect()->back()->withErrors(['expense_report' => $e->getMessage()]);
        }

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Comprobación enviada a contabilidad.'));
    }

    /**
     * Quita una factura que aún no se envía o que contabilidad rechazó.
     */
    public function destroy(ExpenseRequest $expenseRequest, ExpenseReport $expenseReport): RedirectResponse
    {
        $this->authorize('submitExpenseReport', $expenseRequest);
        abort_unless((int) $expenseReport->expense_request_id === (int) $expenseRequest->id, 404);

        if (! in_array($expenseReport->status, [ExpenseReportStatus::Submitted, ExpenseReportStatus::Rejected], true)) {
            return redirect()->back()->withErrors(['expense_report' => __('Esta factura ya no se puede quitar.')]);
        }

        // Se libera el UUID para poder volver a cargar la misma factura.
        $expenseReport->update(['status' => ExpenseReportStatus::Cancelled, 'cfdi_uuid' => null]);

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Factura quitada.'));
    }

    public function updateTolerance(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('expense_request.review_accounting'), 403);

        $data = $request->validate([
            'over_cap_tolerance_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        AppSetting::put(AppSetting::OVER_CAP_TOLERANCE_PERCENT, (string) $data['over_cap_tolerance_percent']);

        return redirect()->back()->with('status', __('Tolerancia guardada.'));
    }

    /**
     * Días en que sale el recordatorio de saldo pendiente y cada cuánto se repite después.
     */
    public function updateReminders(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('admin.reminders.manage'), 403);

        $data = $request->validate([
            'days' => ['required', 'array', 'min:1', 'max:10'],
            'days.*' => ['integer', 'min:1', 'max:365', 'distinct'],
            'repeat_days' => ['required', 'integer', 'min:0', 'max:90'],
        ]);

        $days = array_map('intval', $data['days']);
        sort($days);
        AppSetting::put(AppSetting::SETTLEMENT_REMINDER_DAYS, implode(',', $days));
        AppSetting::put(AppSetting::SETTLEMENT_REMINDER_REPEAT_DAYS, (string) $data['repeat_days']);

        return redirect()->back()->with('status', __('Recordatorios guardados.'));
    }

    public function approve(
        ApproveExpenseReportRequest $request,
        ExpenseRequest $expenseRequest,
        ApproveExpenseReport $approveReport,
        ?ExpenseReport $expenseReport = null,
    ): RedirectResponse {
        $report = $this->resolveReport($expenseRequest, $expenseReport)
            ?? $expenseRequest->expenseReports()
                ->where('status', ExpenseReportStatus::AccountingReview)
                ->orderBy('id')
                ->first();
        abort_if($report === null, 404);

        try {
            $approveReport->approve(
                $expenseRequest,
                $report,
                $request->user(),
                $request->filled('note') ? $request->string('note')->toString() : null,
            );
        } catch (InvalidExpenseReportException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['expense_report' => $e->getMessage()]);
        }

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Comprobación aprobada.'));
    }

    public function reject(
        RejectExpenseReportRequest $request,
        ExpenseRequest $expenseRequest,
        RejectExpenseReport $rejectReport,
        ?ExpenseReport $expenseReport = null,
    ): RedirectResponse {
        $report = $this->resolveReport($expenseRequest, $expenseReport)
            ?? $expenseRequest->expenseReports()
                ->where('status', ExpenseReportStatus::AccountingReview)
                ->orderBy('id')
                ->first();
        abort_if($report === null, 404);

        try {
            $rejectReport->reject(
                $expenseRequest,
                $report,
                $request->user(),
                $request->string('note')->toString(),
            );
        } catch (InvalidExpenseReportException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['expense_report' => $e->getMessage()]);
        }

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Comprobación rechazada. El solicitante fue notificado.'));
    }

    private function resolveReport(ExpenseRequest $expenseRequest, ?ExpenseReport $report): ?ExpenseReport
    {
        if ($report === null || ! $report->exists) {
            return null;
        }

        if ((int) $report->expense_request_id !== (int) $expenseRequest->id) {
            abort(404);
        }

        return $report;
    }
}
