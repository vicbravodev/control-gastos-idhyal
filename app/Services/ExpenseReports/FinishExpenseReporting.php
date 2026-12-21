<?php

namespace App\Services\ExpenseReports;

use App\Enums\DocumentEventType;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestStatus;
use App\Models\AppSetting;
use App\Models\DocumentEvent;
use App\Models\ExpenseRequest;
use App\Models\User;
use App\Services\Approvals\ExpenseRequestApprovalService;
use App\Services\ExpenseReports\Exceptions\InvalidExpenseReportException;
use App\Services\ExpenseRequests\ExpenseRequestNotificationDispatcher;
use Illuminate\Support\Facades\DB;

/**
 * "Terminé de comprobar": el solicitante manda a contabilidad las facturas cargadas.
 * Hasta entonces contabilidad no las ve. Si lo comprobado rebasa lo aprobado más la
 * tolerancia, se pide una ampliación a la cadena de aprobación.
 */
final class FinishExpenseReporting
{
    public function __construct(
        private readonly ExpenseRequestNotificationDispatcher $notifications,
        private readonly ExpenseRequestApprovalService $approvalService,
        private readonly ExpenseRequestSettler $settler,
    ) {}

    /**
     * @throws InvalidExpenseReportException
     */
    public function finish(ExpenseRequest $expenseRequest, User $actor): void
    {
        [$sentNew, $overCap] = DB::transaction(function () use ($expenseRequest, $actor): array {
            $expenseRequest = ExpenseRequest::query()->whereKey($expenseRequest->id)->lockForUpdate()->firstOrFail();

            if (! in_array($expenseRequest->status, [
                ExpenseRequestStatus::AwaitingExpenseReport,
                ExpenseRequestStatus::ExpenseReportRejected,
            ], true)) {
                throw new InvalidExpenseReportException(__('La solicitud no está esperando comprobación.'));
            }

            $reports = $expenseRequest->expenseReports()->get();
            if ($reports->contains('status', ExpenseReportStatus::Rejected)) {
                throw new InvalidExpenseReportException(__('Corrige o quita las facturas rechazadas antes de enviar.'));
            }

            $drafts = $reports->where('status', ExpenseReportStatus::Submitted);
            // Sin facturas nuevas vale solo si ya hay aprobadas (p. ej. quitó la rechazada).
            if ($drafts->isEmpty() && ! $reports->contains('status', ExpenseReportStatus::Approved)) {
                throw new InvalidExpenseReportException(__('Carga al menos una factura antes de enviar.'));
            }

            foreach ($drafts as $report) {
                $report->update(['status' => ExpenseReportStatus::AccountingReview, 'submitted_at' => now()]);
            }

            $expenseRequest->update(['status' => ExpenseRequestStatus::ExpenseReportInReview]);

            DocumentEvent::query()->create([
                'subject_type' => $expenseRequest->getMorphClass(),
                'subject_id' => $expenseRequest->getKey(),
                'event_type' => DocumentEventType::ExpenseReportSubmitted,
                'actor_user_id' => $actor->id,
                'note' => '-',
                'metadata' => ['expense_report_ids' => $drafts->pluck('id')->values()->all()],
            ]);

            $approved = (int) ($expenseRequest->approved_amount_cents ?? 0);
            $excess = $expenseRequest->recognizedReportedCents() - $approved;

            return [
                $drafts->isNotEmpty(),
                ! $expenseRequest->is_reimbursement
                    && $approved > 0
                    && $excess > AppSetting::overCapToleranceCents($approved),
            ];
        });

        // ponytail: una sola ampliación por solicitud; si un segundo envío rebasa otra vez, contabilidad lo ve al revisar.
        if ($overCap) {
            $this->approvalService->requestOverCapExtension($expenseRequest);
        }

        // Si no mandó nada nuevo y todo está aprobado, se liquida ya.
        DB::transaction(fn () => $this->settler->settleIfReady($expenseRequest, $actor));

        if (! $sentNew) {
            return;
        }

        DB::afterCommit(function () use ($expenseRequest): void {
            $fresh = $expenseRequest->fresh(['user']);
            if ($fresh !== null) {
                $this->notifications->notifyAccountingOnExpenseReportSubmitted($fresh);
            }
        });
    }
}
