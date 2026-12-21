<?php

namespace App\Notifications\ExpenseRequests;

use App\Models\ExpenseRequest;
use App\Models\Payment;
use App\Notifications\ExpenseRequests\Concerns\BuildsExpenseRequestMail;
use App\Notifications\ExpenseRequests\Concerns\RespectsMailPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExpenseRequestPaidNotification extends Notification implements ShouldQueue
{
    use BuildsExpenseRequestMail;
    use Queueable;
    use RespectsMailPreferences;

    public function __construct(
        public ExpenseRequest $expenseRequest,
        public Payment $payment,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->expenseRequestMail(
            $this->expenseRequest, $notifiable,
            __('Solicitud pagada'),
            __('Contabilidad registró el pago de tu solicitud por :amount.', ['amount' => self::money((int) $this->payment->amount_cents)]),
        );

        return $this->viewRequestAction($mail->line(__('Cuando tengas las facturas, sube la comprobación del gasto.')), $this->expenseRequest);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'expense_request.paid',
            'expense_request_id' => $this->expenseRequest->id,
            'payment_id' => $this->payment->id,
            'folio' => $this->expenseRequest->folio,
            'amount_cents' => $this->payment->amount_cents,
        ];
    }
}
