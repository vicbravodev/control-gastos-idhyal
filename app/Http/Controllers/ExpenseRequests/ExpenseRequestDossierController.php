<?php

namespace App\Http\Controllers\ExpenseRequests;

use App\Http\Controllers\Controller;
use App\Models\ExpenseRequest;
use App\Services\Materiality\ExpenseDossier;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExpenseRequestDossierController extends Controller
{
    /**
     * Descarga el expediente de materialidad (ZIP). Solo contabilidad.
     */
    public function __invoke(Request $request, ExpenseRequest $expenseRequest, ExpenseDossier $dossier): BinaryFileResponse
    {
        $this->authorize('view', $expenseRequest);
        abort_unless($request->user()->hasPermission('expense_request.review_accounting'), 403);

        return response()
            ->download($dossier->build($expenseRequest), $dossier->fileName($expenseRequest), ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }
}
