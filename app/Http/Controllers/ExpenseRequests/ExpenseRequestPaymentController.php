<?php

namespace App\Http\Controllers\ExpenseRequests;

use App\Enums\ExpenseRequestStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\ExpenseRequests\StoreExpenseRequestPaymentRequest;
use App\Models\ExpenseRequest;
use App\Models\Payment;
use App\Services\Payments\Exceptions\InvalidExpenseRequestPaymentException;
use App\Services\Payments\RecordExpenseRequestPayment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseRequestPaymentController extends Controller
{

    public function store(
        StoreExpenseRequestPaymentRequest $request,
        ExpenseRequest $expenseRequest,
        RecordExpenseRequestPayment $recordPayment,
    ): RedirectResponse {
        try {
            $recordPayment->record(
                $expenseRequest,
                $request->user(),
                $request->integer('amount_cents'),
                PaymentMethod::from($request->string('payment_method')->toString()),
                $request->date('paid_on'),
                $request->filled('transfer_reference') ? $request->string('transfer_reference')->toString() : null,
                $request->file('evidence'),
            );
        } catch (InvalidExpenseRequestPaymentException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Pago registrado. El solicitante fue notificado.'));
    }
}
