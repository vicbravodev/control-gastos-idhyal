<?php

namespace App\Services\ExpenseRequests;

use App\Support\PdfDocument;
use App\Models\ExpenseRequest;
use Illuminate\Http\Response;

final class ExpenseRequestSubmissionReceiptPdf
{
    public function download(ExpenseRequest $expenseRequest): Response
    {
        $expenseRequest->load(['user', 'expenseConcept', 'approvals.approver']);

        $filename = 'acuse-solicitud-'.($expenseRequest->folio ?? $expenseRequest->id).'.pdf';

        $pdf = PdfDocument::make('pdf.expense-request-submission', [
            'expenseRequest' => $expenseRequest,
            'generatedAt' => now(),
        ]);

        return $pdf->download($filename);
    }
}
