<?php

namespace App\Http\Controllers\ExpenseConcepts;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExpenseConcepts\StoreExpenseConceptRequest;
use App\Http\Requests\ExpenseConcepts\UpdateExpenseConceptRequest;
use App\Models\ExpenseConcept;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseConceptController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', ExpenseConcept::class);

        // Pocos conceptos: se traen todos y la lista filtra en el navegador.
        $concepts = ExpenseConcept::query()
            ->withCount('expenseRequests')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (ExpenseConcept $c): array => $this->presentRow($c));

        return Inertia::render('expense-concepts/index', [
            'concepts' => $concepts,
            'nextSortOrder' => (int) ExpenseConcept::query()->max('sort_order') + 10,
        ]);
    }

    public function store(StoreExpenseConceptRequest $request): RedirectResponse
    {
        ExpenseConcept::query()->create([
            'name' => $request->string('name')->toString(),
            'is_active' => $request->boolean('is_active', true),
            'sort_order' => $request->integer('sort_order', 0),
        ]);

        return redirect()
            ->route('expense-concepts.index')
            ->with('status', __('Concepto creado.'));
    }

    public function update(UpdateExpenseConceptRequest $request, ExpenseConcept $expense_concept): RedirectResponse
    {
        $validated = $request->validated();

        $expense_concept->update([
            'name' => $validated['name'],
            'is_active' => (bool) $validated['is_active'],
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ]);

        return redirect()
            ->route('expense-concepts.index')
            ->with('status', __('Concepto actualizado.'));
    }

    public function destroy(ExpenseConcept $expense_concept): RedirectResponse
    {
        $this->authorize('delete', $expense_concept);

        $expense_concept->delete();

        return redirect()
            ->route('expense-concepts.index')
            ->with('status', __('Concepto eliminado.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRow(ExpenseConcept $c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'is_active' => $c->is_active,
            'sort_order' => $c->sort_order,
            'expense_requests_count' => (int) $c->expense_requests_count,
        ];
    }
}
