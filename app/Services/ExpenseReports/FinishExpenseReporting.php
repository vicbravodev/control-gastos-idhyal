<?php

namespace App\Services\ExpenseReports;

use App\Enums\ApprovalInstanceStatus;
use App\Enums\DocumentEventType;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestApprovalReason;
use App\Enums\ExpenseRequestStatus;
use App\Models\DocumentEvent;
use App\Models\ExpenseRequest;
use App\Models\User;
use App\Services\Approvals\ExpenseRequestApprovalService;
use App\Services\ExpenseReports\Exceptions\InvalidExpenseReportException;
use App\Services\ExpenseRequests\ExpenseRequestNotificationDispatcher;
use App\Services\Materiality\ExpenseEvidenceRequirements;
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
        $sentNew = DB::transaction(function () use ($expenseRequest, $actor): bool {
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

            if (ExpenseEvidenceRequirements::enabled()) {
                $missing = ExpenseEvidenceRequirements::missingMessage($drafts->values());
                if ($missing !== null) {
                    throw new InvalidExpenseReportException($missing);
                }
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

            $this->resolveExcess($expenseRequest);

            return $drafts->isNotEmpty();
        });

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

    /**
     * Lo que rebase lo cubierto pide ampliación. Solo hay una por solicitud: si ya se
     * pidió o no hay política activa, no se deja enviar (no se liquida un excedente sin aprobar).
     *
     * @throws InvalidExpenseReportException
     */
    private function resolveExcess(ExpenseRequest $expenseRequest): void
    {
        $expenseRequest->load('approvals');
        $extension = $expenseRequest->approvals
            ->filter(fn ($a) => $a->reason === ExpenseRequestApprovalReason::OverCapExtension);
        $pendingExtension = $extension->where('status', ApprovalInstanceStatus::Pending);

        $overCap = ! $expenseRequest->is_reimbursement
            && (int) $expenseRequest->approved_amount_cents > 0
            && $expenseRequest->recognizedReportedCents() > $expenseRequest->coveredReportedCents();

        if (! $overCap) {
            // Ya no rebasa (p. ej. quitó facturas): la ampliación pendiente sobra.
            foreach ($pendingExtension as $row) {
                $row->update(['status' => ApprovalInstanceStatus::Skipped]);
            }

            return;
        }

        // Pendiente: se espera. Negada: al liquidar solo se reconoce lo aprobado.
        if ($pendingExtension->isNotEmpty() || $extension->contains('status', ApprovalInstanceStatus::Rejected)) {
            return;
        }

        if ($extension->isNotEmpty() || ! $this->approvalService->requestOverCapExtension($expenseRequest)) {
            throw new InvalidExpenseReportException(__(
                'Lo comprobado rebasa lo autorizado y ya no se puede pedir otra ampliación. Quita facturas hasta :monto o habla con contabilidad.',
                ['monto' => '$'.number_format($expenseRequest->coveredReportedCents() / 100, 2)],
            ));
        }
    }
}
