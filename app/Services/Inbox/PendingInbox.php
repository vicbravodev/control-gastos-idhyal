<?php

namespace App\Services\Inbox;

use App\Enums\ApprovalInstanceStatus;
use App\Enums\BudgetStatus;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestStatus;
use App\Enums\SettlementStatus;
use App\Models\Budget;
use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Models\Payment;
use App\Models\Settlement;
use App\Models\User;
use App\Services\Approvals\ApprovalTerritory;
use App\Services\Approvals\ExpenseRequestApprovalService;
use App\Services\Budgets\ExpenseRequestBudgetCheck;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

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

    public function __construct(
        private ExpenseRequestApprovalService $approvals,
        private ExpenseRequestBudgetCheck $budgetCheck,
    ) {}

    /**
     * @return list<array<string, mixed>> Lo más viejo primero.
     */
    public function for(User $user): array
    {
        $rows = [];

        foreach ($this->approvals->pendingFor($user) as $approval) {
            $check = $this->budgetCheck->check($approval->expenseRequest);
            $rows[] = $this->row('approve', $approval->expenseRequest, $approval->expenseRequest->requested_amount_cents, $approval->created_at) + [
                'step' => $approval->step_order,
                // Cuánto quedaría en el presupuesto si se aprueba. Solo informa.
                'budget_after_cents' => $check ? $check['available_cents'] - $check['requested_cents'] : null,
            ];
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
        return $this->inFlightQuery($user)
            ->with(['approvals' => fn ($q) => $q->where('status', ApprovalInstanceStatus::Pending)->orderBy('step_order')->with('approver')])
            ->latest('updated_at')
            ->limit(10)
            ->get()
            ->map(fn (ExpenseRequest $r) => [
                'expense_request_id' => $r->id,
                'folio' => $r->folio,
                'concept_label' => $r->conceptLabel(),
                'status' => $r->status->value,
                'amount_cents' => (int) ($r->approved_amount_cents ?? $r->requested_amount_cents),
                'created_at' => $r->created_at?->toIso8601String(),
                'holder' => $this->holder($r),
                'updated_at' => $r->updated_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * Cuántas solicitudes suyas siguen abiertas y cuánto dinero suman.
     *
     * @return array{active: int, amount_cents: int}
     */
    public function statsFor(User $user): array
    {
        $open = ExpenseRequest::query()
            ->where('user_id', $user->id)
            ->whereNotIn('status', [ExpenseRequestStatus::Closed, ExpenseRequestStatus::Cancelled, ExpenseRequestStatus::Rejected]);

        return [
            'active' => (clone $open)->count(),
            'amount_cents' => (int) (clone $open)->sum(DB::raw('coalesce(approved_amount_cents, requested_amount_cents)')),
        ];
    }

    /** Quién la tiene ahora: el aprobador del paso pendiente o contabilidad. */
    /**
     * El presupuesto vigente del territorio de quien aprueba, para la tarjeta del inicio.
     *
     * @return array{label: string, limit_cents: int, available_cents: int}|null
     */
    public function territoryBudgetFor(User $user): ?array
    {
        [$type, $id] = $user->state_id !== null ? ['state', $user->state_id] : ['region', $user->region_id];
        if ($id === null) {
            return null;
        }

        $budget = Budget::query()
            ->where('status', BudgetStatus::Active)
            ->where('budgetable_type', $type)
            ->where('budgetable_id', $id)
            ->whereDate('period_starts_on', '<=', today())
            ->whereDate('period_ends_on', '>=', today())
            ->first();

        return $budget ? [
            'label' => $budget->budgetableLabel(),
            'limit_cents' => (int) $budget->amount_limit_cents,
            'available_cents' => (int) $budget->amount_limit_cents - $budget->netCommittedCents(),
        ] : null;
    }

    private function holder(ExpenseRequest $r): string
    {
        $approval = $r->approvals->first();

        if ($approval !== null) {
            return $approval->approver?->name ?? $approval->approver?->display_name ?? $approval->approver_type->label();
        }

        return in_array($r->status, [ExpenseRequestStatus::Submitted, ExpenseRequestStatus::ApprovalInProgress], true)
            ? 'Aprobadores'
            : 'Contabilidad';
    }

    private function inFlightQuery(User $user)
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
            ]);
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
