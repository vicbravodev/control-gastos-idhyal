<?php

use App\Http\Controllers\ExpenseRequests\ExpenseReportController;
use App\Http\Controllers\ExpenseRequests\ExpenseReportEvidenceController;
use App\Http\Controllers\ExpenseRequests\ExpenseRequestApprovalController;
use App\Http\Controllers\ExpenseRequests\ExpenseRequestController;
use App\Http\Controllers\ExpenseRequests\ExpenseRequestDossierController;
use App\Http\Controllers\ExpenseRequests\ExpenseRequestPaymentController;
use App\Http\Controllers\ExpenseRequests\ExpenseRequestSettlementController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function (): void {
    // Las bandejas de antes viven ahora en Pendientes, con su ficha puesta.
    Route::redirect('expense-requests/approvals/pending', '/dashboard?kind=approve')->name('expense-requests.approvals.pending');
    Route::redirect('expense-requests/payments/pending', '/dashboard?kind=pay')->name('expense-requests.payments.pending');
    Route::redirect('expense-requests/expense-reports/pending-review', '/dashboard?kind=review')->name('expense-requests.expense-reports.pending-review');
    Route::redirect('expense-requests/settlements/pending-balances', '/dashboard?kind=settle')->name('expense-requests.settlements.pending-balances');

    Route::get('expense-requests/expense-reports/tolerance', [ExpenseReportController::class, 'tolerance'])
        ->name('expense-requests.expense-reports.tolerance');

    Route::put('expense-requests/expense-reports/tolerance', [ExpenseReportController::class, 'updateTolerance'])
        ->name('expense-requests.expense-reports.tolerance.update');
    Route::put('expense-requests/settlements/reminders', [ExpenseReportController::class, 'updateReminders'])
        ->name('expense-requests.settlements.reminders.update');

    Route::post('expense-requests/{expenseRequest}/expense-reports/finish', [ExpenseReportController::class, 'finish'])
        ->name('expense-requests.expense-reports.finish');

    Route::delete('expense-requests/{expenseRequest}/expense-reports/{expenseReport}', [ExpenseReportController::class, 'destroy'])
        ->name('expense-requests.expense-reports.destroy');

    // Scoped per-receipt endpoints.
    Route::post('expense-requests/{expenseRequest}/expense-reports/{expenseReport}/submit', [ExpenseReportController::class, 'submit'])
        ->name('expense-requests.expense-reports.submit');

    Route::post('expense-requests/{expenseRequest}/expense-reports/{expenseReport}/approve', [ExpenseReportController::class, 'approve'])
        ->name('expense-requests.expense-reports.approve');

    Route::post('expense-requests/{expenseRequest}/expense-reports/{expenseReport}/reject', [ExpenseReportController::class, 'reject'])
        ->name('expense-requests.expense-reports.reject');

    // Evidencia de materialidad por comprobación.
    Route::get('expense-requests/{expenseRequest}/expediente', ExpenseRequestDossierController::class)
        ->name('expense-requests.dossier');
    Route::post('expense-requests/{expenseRequest}/expense-reports/{expenseReport}/evidence', [ExpenseReportEvidenceController::class, 'store'])
        ->name('expense-requests.expense-reports.evidence.store');
    Route::delete('expense-requests/{expenseRequest}/expense-reports/{expenseReport}/evidence/{evidence}', [ExpenseReportEvidenceController::class, 'destroy'])
        ->name('expense-requests.expense-reports.evidence.destroy');
    Route::get('expense-requests/{expenseRequest}/expense-reports/{expenseReport}/evidence/{evidence}', [ExpenseReportEvidenceController::class, 'download'])
        ->name('expense-requests.expense-reports.evidence.download');

    // "Add a new receipt" — POST without id creates a new receipt and submits in one call.
    Route::post('expense-requests/{expenseRequest}/expense-reports', [ExpenseReportController::class, 'submit'])
        ->name('expense-requests.expense-reports.store');

    // Backward-compat aliases used by older clients/tests.
    Route::post('expense-requests/{expenseRequest}/expense-report/submit', [ExpenseReportController::class, 'submit'])
        ->name('expense-requests.expense-report.submit');

    Route::post('expense-requests/{expenseRequest}/expense-report/approve/{expenseReport?}', [ExpenseReportController::class, 'approve'])
        ->name('expense-requests.expense-report.approve');

    Route::post('expense-requests/{expenseRequest}/expense-report/reject/{expenseReport?}', [ExpenseReportController::class, 'reject'])
        ->name('expense-requests.expense-report.reject');

    Route::post('expense-requests/{expenseRequest}/settlement/liquidation', [ExpenseRequestSettlementController::class, 'storeLiquidation'])
        ->name('expense-requests.settlement.liquidation.store');

    Route::post('expense-requests/{expenseRequest}/settlement/close', [ExpenseRequestSettlementController::class, 'close'])
        ->name('expense-requests.settlement.close');

    Route::post('expense-requests/{expenseRequest}/payments', [ExpenseRequestPaymentController::class, 'store'])
        ->name('expense-requests.payments.store');

    Route::post('expense-requests/{expenseRequest}/cancel', [ExpenseRequestController::class, 'cancel'])
        ->name('expense-requests.cancel');

    Route::post('expense-requests/{expense_request}/submission-attachments', [ExpenseRequestController::class, 'storeSubmissionAttachments'])
        ->name('expense-requests.submission-attachments.store');

    Route::delete('expense-requests/{expense_request}/submission-attachments/{attachment}', [ExpenseRequestController::class, 'destroySubmissionAttachment'])
        ->name('expense-requests.submission-attachments.destroy');

    Route::get('expense-requests/{expense_request}/submission-attachments/{attachment}', [ExpenseRequestController::class, 'downloadSubmissionAttachment'])
        ->name('expense-requests.submission-attachments.download');

    Route::post('expense-requests/{expenseRequest}/approvals/{approval}/approve', [ExpenseRequestApprovalController::class, 'approve'])
        ->name('expense-requests.approvals.approve');

    Route::post('expense-requests/{expenseRequest}/approvals/{approval}/reject', [ExpenseRequestApprovalController::class, 'reject'])
        ->name('expense-requests.approvals.reject');

    Route::post('expense-requests/{expenseRequest}/approvals/rebuild-workflow', [ExpenseRequestApprovalController::class, 'rebuildWorkflow'])
        ->name('expense-requests.approvals.rebuild-workflow');

    Route::get('expense-requests/{expense_request}/receipts/submission', [ExpenseRequestController::class, 'downloadSubmissionReceipt'])
        ->name('expense-requests.receipts.submission');

    Route::get('expense-requests/{expense_request}/receipts/final-approval', [ExpenseRequestController::class, 'downloadFinalApprovalReceipt'])
        ->name('expense-requests.receipts.final-approval');

    Route::get('expense-requests/{expense_request}/receipts/payment', [ExpenseRequestController::class, 'downloadPaymentReceipt'])
        ->name('expense-requests.receipts.payment');

    Route::get('expense-requests/{expense_request}/receipts/settlement-liquidation', [ExpenseRequestController::class, 'downloadSettlementLiquidationReceipt'])
        ->name('expense-requests.receipts.settlement-liquidation');

    Route::get('expense-requests/{expense_request}/receipts/expense-report-verification', [ExpenseRequestController::class, 'downloadExpenseReportVerificationReceipt'])
        ->name('expense-requests.receipts.expense-report-verification');

    Route::get('expense-requests/{expense_request}/expense-reports/verification/{attachment}', [ExpenseRequestController::class, 'downloadExpenseReportVerificationAttachment'])
        ->name('expense-requests.expense-reports.verification-attachment');

    Route::get('expense-requests/{expense_request}/settlements/liquidation-evidence/{attachment}', [ExpenseRequestController::class, 'downloadSettlementLiquidationEvidence'])
        ->name('expense-requests.settlements.liquidation-evidence');

    Route::get('expense-requests/{expense_request}/payments/payment-evidence/{attachment}', [ExpenseRequestController::class, 'downloadPaymentEvidence'])
        ->name('expense-requests.payments.payment-evidence');

    Route::get('expense-requests/search', [ExpenseRequestController::class, 'search'])
        ->name('expense-requests.search');

    Route::get('expense-requests/export', [ExpenseRequestController::class, 'export'])
        ->name('expense-requests.export');

    Route::get('expense-requests/reimbursements/create', [ExpenseRequestController::class, 'createReimbursement'])
        ->name('expense-requests.reimbursements.create');
    Route::post('expense-requests/reimbursements', [ExpenseRequestController::class, 'storeReimbursement'])
        ->name('expense-requests.reimbursements.store');

    Route::resource('expense-requests', ExpenseRequestController::class)->except(['destroy']);
});
