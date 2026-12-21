<?php

namespace App\Services\Budgets;

use App\Enums\BudgetLedgerEntryType;
use App\Models\BudgetLedgerEntry;
use App\Models\ExpenseRequest;

/**
 * Aviso para el aprobador: cuánto queda en el presupuesto que afectaría la
 * solicitud y si la rebasa. No bloquea nada.
 */
final class ExpenseRequestBudgetCheck
{
    public function __construct(
        private readonly ExpenseRequestBudgetResolver $resolver,
    ) {}

    /**
     * @return array{budget_label: string, limit_cents: int, available_cents: int, requested_cents: int, exceeds: bool}|null
     */
    public function check(ExpenseRequest $expenseRequest): ?array
    {
        $budget = $this->resolver->resolve($expenseRequest);
        if ($budget === null) {
            return null;
        }

        $committed = $budget->netCommittedCents();

        // Si la solicitud ya apartó su monto, no se cuenta dos veces.
        $ownCommit = (int) BudgetLedgerEntry::query()
            ->where('budget_id', $budget->id)
            ->where('source_type', $expenseRequest->getMorphClass())
            ->where('source_id', $expenseRequest->getKey())
            ->where('entry_type', BudgetLedgerEntryType::Commit)
            ->sum('amount_cents');

        $available = (int) $budget->amount_limit_cents - ($committed - $ownCommit);
        $requested = (int) ($expenseRequest->approved_amount_cents ?? $expenseRequest->requested_amount_cents);

        return [
            'budget_label' => $budget->budgetableLabel(),
            'limit_cents' => (int) $budget->amount_limit_cents,
            'available_cents' => $available,
            'requested_cents' => $requested,
            'exceeds' => $requested > $available,
        ];
    }
}
