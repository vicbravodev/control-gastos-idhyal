<?php

namespace App\Services\ExpenseReports;

use App\Enums\DocumentEventType;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestStatus;
use App\Models\DocumentEvent;
use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Models\Settlement;
use App\Models\User;
use App\Services\ExpenseReports\Exceptions\InvalidExpenseReportException;
use App\Services\ExpenseRequests\ExpenseRequestNotificationDispatcher;
use App\Services\Materiality\ExpenseEvidenceRequirements;
use App\Services\Sat\CfdiSatVerifier;
use App\Services\Sat\SatCfdiVerification;
use Illuminate\Support\Facades\DB;

final class ApproveExpenseReport
{
    public function __construct(
        private readonly ExpenseRequestNotificationDispatcher $notifications,
        private readonly ExpenseRequestSettler $settler,
    ) {}

    /**
     * @throws InvalidExpenseReportException
     */
    public function approve(
        ExpenseRequest $expenseRequest,
        ExpenseReport $report,
        User $actor,
        ?string $note,
    ): ?Settlement {
        if ((int) $report->expense_request_id !== (int) $expenseRequest->id) {
            throw new InvalidExpenseReportException(__('La comprobación no pertenece a esta solicitud.'));
        }

        if ($report->status !== ExpenseReportStatus::AccountingReview) {
            throw new InvalidExpenseReportException(__('La comprobación no está en revisión contable.'));
        }

        if ($expenseRequest->status !== ExpenseRequestStatus::ExpenseReportInReview) {
            throw new InvalidExpenseReportException(__('La solicitud no está en revisión de comprobación.'));
        }

        if (ExpenseEvidenceRequirements::enabled()) {
            $missingEvidence = ExpenseEvidenceRequirements::missingMessage([$report]);
            if ($missingEvidence !== null) {
                throw new InvalidExpenseReportException(__('No se puede aprobar. :reason Recházala con motivo para que la completen.', ['reason' => $missingEvidence]));
            }
        }

        if (CfdiSatVerifier::enabled()) {
            $satBlockingReason = SatCfdiVerification::fromReport($report)->blockingReason();
            if ($satBlockingReason !== null) {
                throw new InvalidExpenseReportException(__('No se puede aprobar: :reason', ['reason' => $satBlockingReason]));
            }
        }

        $settlement = DB::transaction(function () use ($expenseRequest, $report, $actor, $note): ?Settlement {
            $report->update([
                'status' => ExpenseReportStatus::Approved,
                'reviewer_user_id' => $actor->id,
                'reviewed_at' => now(),
            ]);

            DocumentEvent::query()->create([
                'subject_type' => $expenseRequest->getMorphClass(),
                'subject_id' => $expenseRequest->getKey(),
                'event_type' => DocumentEventType::ExpenseReportApproved,
                'actor_user_id' => $actor->id,
                'note' => $note !== null && $note !== '' ? $note : '-',
                'metadata' => [
                    'expense_report_id' => $report->id,
                ],
            ]);

            return $this->settler->settleIfReady($expenseRequest, $actor);
        });

        DB::afterCommit(function () use ($expenseRequest, $settlement): void {
            if ($settlement === null) {
                return;
            }
            $fresh = $expenseRequest->fresh(['user']);
            if ($fresh !== null) {
                $this->notifications->notifyRequesterOnExpenseReportApproved($fresh, $settlement);
            }
        });

        return $settlement;
    }
}
