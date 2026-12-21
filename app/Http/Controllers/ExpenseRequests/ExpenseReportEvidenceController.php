<?php

namespace App\Http\Controllers\ExpenseRequests;

use App\Enums\ExpenseReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ExpenseRequests\StoreExpenseReportEvidenceRequest;
use App\Models\Attachment;
use App\Models\ExpenseReport;
use App\Models\ExpenseReportEvidence;
use App\Models\ExpenseRequest;
use App\Services\Materiality\ExpenseEvidenceRequirements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Evidencia de materialidad por comprobación: fotos, contratos, entregables o notas.
 */
class ExpenseReportEvidenceController extends Controller
{
    public function store(
        StoreExpenseReportEvidenceRequest $request,
        ExpenseRequest $expenseRequest,
        ExpenseReport $expenseReport,
    ): RedirectResponse {
        abort_unless((int) $expenseReport->expense_request_id === (int) $expenseRequest->id, 404);

        DB::transaction(function () use ($request, $expenseReport): void {
            $evidence = ExpenseReportEvidence::query()->create([
                'expense_report_id' => $expenseReport->id,
                'kind' => $request->string('kind')->toString(),
                'note' => $request->filled('note') ? trim($request->string('note')->toString()) : null,
                'uploaded_by_user_id' => $request->user()->id,
            ]);

            $file = $request->file('file');
            if ($file === null) {
                return;
            }

            $path = $file->store('expense-reports/'.$expenseReport->id.'/evidence', 'local');
            if ($path === false) {
                throw new \RuntimeException(__('No se pudo guardar la evidencia.'));
            }

            Attachment::query()->create([
                'attachable_type' => $evidence->getMorphClass(),
                'attachable_id' => $evidence->getKey(),
                'uploaded_by_user_id' => $request->user()->id,
                'disk' => 'local',
                'path' => $path,
                'original_filename' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size_bytes' => $file->getSize(),
            ]);
        });

        return redirect()
            ->to(route('expense-requests.show', $expenseRequest).'#report-'.$expenseReport->id)
            ->with('status', __('Evidencia agregada.'));
    }

    public function destroy(
        Request $request,
        ExpenseRequest $expenseRequest,
        ExpenseReport $expenseReport,
        ExpenseReportEvidence $evidence,
    ): RedirectResponse {
        $this->assertBelongs($expenseRequest, $expenseReport, $evidence);
        abort_unless(ExpenseEvidenceRequirements::canEdit($request->user(), $expenseReport), 403);

        DB::transaction(function () use ($evidence): void {
            $attachment = $evidence->attachment;
            if ($attachment !== null) {
                Storage::disk($attachment->disk)->delete($attachment->path);
                $attachment->delete();
            }
            $evidence->delete();
        });

        return redirect()
            ->to(route('expense-requests.show', $expenseRequest).'#report-'.$expenseReport->id)
            ->with('status', __('Evidencia quitada.'));
    }

    public function download(
        Request $request,
        ExpenseRequest $expenseRequest,
        ExpenseReport $expenseReport,
        ExpenseReportEvidence $evidence,
    ): SymfonyResponse {
        $this->assertBelongs($expenseRequest, $expenseReport, $evidence);
        $this->authorize('view', $expenseRequest);

        // Un borrador solo lo ve quien lo está armando.
        abort_if(
            $expenseReport->status === ExpenseReportStatus::Submitted && $request->user()->id !== $expenseRequest->user_id,
            403,
        );

        $attachment = $evidence->attachment;
        abort_if($attachment === null, 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_filename);
    }

    private function assertBelongs(ExpenseRequest $expenseRequest, ExpenseReport $expenseReport, ExpenseReportEvidence $evidence): void
    {
        abort_unless(
            (int) $expenseReport->expense_request_id === (int) $expenseRequest->id
                && (int) $evidence->expense_report_id === (int) $expenseReport->id,
            404,
        );
    }
}
