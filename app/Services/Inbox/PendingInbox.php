<?php

namespace App\Services\Inbox;

use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestStatus;
use App\Enums\SettlementStatus;
use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Models\Payment;
use App\Models\Settlement;
use App\Models\User;
use App\Services\Approvals\ApprovalTerritory;
use App\Services\Approvals\ExpenseRequestApprovalService;
use Carbon\CarbonInterface;

/**
 * La bandeja "Mis pendientes": todo lo que le toca mover a una persona, en una sola lista.
 * Junta las cuatro bandejas de antes (aprobar, pagar, revisar, cuadrar) y lo que el solicitante
 * debe hacer (comprobar o corregir). Cada fuente respeta la misma autorización que su bandeja.
 */
class PendingInbox
{
    /** Qué falta, en el orden de las fichas de filtro. */
    public const KINDS = [
        'approve' => ['Por aprobar', 'Aprobar', 'Aprobar'],
        'pay' => ['Por pagar', 'Registrar pago', 'Pagar'],
        'review' => ['Por revisar', 'Revisar comprobación', 'Revisar'],
        'settle' => ['Por cuadrar', 'Cuadrar saldo', 'Cuadrar'],
        'report' => ['Por comprobar', 'Comprobar gasto', 'Comprobar'],
        'fix' => ['Por corregir', 'Corregir comprobación', 'Corregir'],
    ];

    public function __construct(private ExpenseRequestApprovalService $approvals) {}

    /**
     * @return list<array<string, mixed>> Lo más viejo primero.
     */
    public function for(User $user): array
    {
        $rows = [];

        foreach ($this->approvals->pendingFor($user) as $approval) {
            $rows[] = $this->row('approve', $approval->expenseRequest, $approval->expenseRequest->requested_amount_cents, $approval->created_at);
        }

        if ($user->can('viewAny', Payment::class)) {
            $this->base()->where('status', ExpenseRequestStatus::PendingPayment)->get()
                ->each(function (ExpenseRequest $r) use (&$rows): void {
                    $rows[] = $this->row('pay', $r, $r->approved_amount_cents ?? $r->requested_amount_cents, $r->updated_at);
                });
        }

        if ($user->can('viewAny', ExpenseReport::class)) {
            ExpenseReport::query()
                ->where('status', ExpenseReportStatus::AccountingReview)
                ->whereHas('expenseRequest', fn ($q) => $q->where('status', ExpenseRequestStatus::ExpenseReportInReview))
                ->with(['expenseRequest.user.state.region', 'expenseRequest.expenseConcept', 'expenseRequest.state.region'])
                ->get()
                // Una solicitud puede llevar varias comprobaciones en revisión: una fila con la suma.
                ->groupBy('expense_request_id')
                ->each(function ($reports) use (&$rows): void {
                    $since = $reports->map(fn (ExpenseReport $r) => $r->submitted_at ?? $r->updated_at)->min();
                    $rows[] = $this->row('review', $reports->first()->expenseRequest, (int) $reports->sum('reported_amount_cents'), $since);
                });
        }

        if ($user->can('viewPendingBalances', Settlement::class)) {
            $this->base()
                ->where('status', ExpenseRequestStatus::SettlementPending)
                ->whereHas('settlement', fn ($q) => $q->whereIn('status', [SettlementStatus::PendingUserReturn, SettlementStatus::PendingCompanyPayment]))
                // Igual que la bandeja de saldos: el coordinador solo ve su territorio.
                ->tap(fn ($q) => ApprovalTerritory::scopeExpenseRequests($q, $user))
                ->with('settlement')
                ->get()
                ->each(function (ExpenseRequest $r) use (&$rows): void {
                    $rows[] = $this->row('settle', $r, abs((int) $r->settlement->difference_cents), $r->settlement->updated_at);
                });
        }

        $this->base()
            ->where('user_id', $user->id)
            ->whereIn('status', [ExpenseRequestStatus::AwaitingExpenseReport, ExpenseRequestStatus::ExpenseReportRejected])
            ->get()
            ->each(function (ExpenseRequest $r) use (&$rows): void {
                $kind = $r->status === ExpenseRequestStatus::ExpenseReportRejected ? 'fix' : 'report';
                $rows[] = $this->row($kind, $r, $r->approved_amount_cents ?? $r->requested_amount_cents, $r->updated_at);
            });

        usort($rows, fn (array $a, array $b) => strcmp((string) $a['waiting_since'], (string) $b['waiting_since']));

        return $rows;
    }

    /**
     * Lo que la persona pidió y está en manos de otros: para que sepa en qué va.
     *
     * @return list<array<string, mixed>>
     */
    public function inFlightFor(User $user): array
    {
        return $this->base()
            ->where('user_id', $user->id)
            ->whereIn('status', [
                ExpenseRequestStatus::Submitted,
                ExpenseRequestStatus::ApprovalInProgress,
                ExpenseRequestStatus::Approved,
                ExpenseRequestStatus::PendingPayment,
                ExpenseRequestStatus::ExpenseReportInReview,
                ExpenseRequestStatus::ExpenseReportApproved,
                ExpenseRequestStatus::SettlementPending,
            ])
            ->latest('updated_at')
            ->limit(10)
            ->get()
            ->map(fn (ExpenseRequest $r) => [
                'expense_request_id' => $r->id,
                'folio' => $r->folio,
                'concept_label' => $r->conceptLabel(),
                'status' => $r->status->value,
                'amount_cents' => (int) ($r->approved_amount_cents ?? $r->requested_amount_cents),
                'updated_at' => $r->updated_at?->toIso8601String(),
            ])
            ->all();
    }

    private function base()
    {
        return ExpenseRequest::query()->with(['user.state.region', 'expenseConcept', 'state.region']);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $kind, ExpenseRequest $r, ?int $amountCents, ?CarbonInterface $since): array
    {
        return [
            'kind' => $kind,
            'expense_request_id' => $r->id,
            'folio' => $r->folio,
            'concept_label' => $r->conceptLabel(),
            'requester_name' => $r->user?->name,
            'is_reimbursement' => (bool) $r->is_reimbursement,
            // Sin estado en la solicitud, el de quien la pide.
            'region' => collect([($r->state ?? $r->user?->state)?->region?->name, ($r->state ?? $r->user?->state)?->name])->filter()->implode(' · '),
            'amount_cents' => (int) ($amountCents ?? 0),
            'waiting_since' => $since?->toIso8601String(),
        ];
    }
}
