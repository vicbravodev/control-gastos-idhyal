<?php

namespace App\Services\ExpenseRequests;

use App\Support\PdfDocument;
use App\Models\ExpenseRequest;
use Illuminate\Http\Response;

final class ExpenseRequestFinalApprovalReceiptPdf
{
    public function download(ExpenseRequest $expenseRequest): Response
    {
        $expenseRequest->load([
            'user',
            'expenseConcept',
            'approvals' => fn ($q) => $q->orderBy('step_order'),
            'approvals.approver',
            'approvals.actor',
        ]);

        $filename = 'recibo-aprobacion-'.($expenseRequest->folio ?? $expenseRequest->id).'.pdf';

        $pdf = PdfDocument::make('pdf.expense-request-final-approval', [
            'expenseRequest' => $expenseRequest,
            'generatedAt' => now(),
        ]);

        return $pdf->download($filename);
    }
}
