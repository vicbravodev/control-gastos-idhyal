<?php

namespace App\Notifications\ExpenseRequests;

use App\Models\ExpenseRequest;
use App\Models\Settlement;
use App\Notifications\ExpenseRequests\Concerns\BuildsExpenseRequestMail;
use App\Notifications\ExpenseRequests\Concerns\RespectsMailPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SettlementPendingReminderNotification extends Notification implements ShouldQueue
{
    use BuildsExpenseRequestMail;
    use Queueable;
    use RespectsMailPreferences;

    public function __construct(
        public ExpenseRequest $expenseRequest,
        public Settlement $settlement,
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
        $diff = (int) $this->settlement->difference_cents;
        $mail = $this->expenseRequestMail(
            $this->expenseRequest, $notifiable,
            __('Recordatorio: saldo pendiente'),
            __('Esta solicitud tiene un saldo de comprobación pendiente de liquidar.'),
            showRequester: true,
        );

        if ($diff !== 0) {
            $mail->line($diff > 0
                ? __('El solicitante debe devolver :amount.', ['amount' => self::money($diff)])
                : __('La empresa debe reembolsar :amount.', ['amount' => self::money(-$diff)]));
        }

        return $this->viewRequestAction($mail, $this->expenseRequest);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'expense_request.settlement_pending_reminder',
            'expense_request_id' => $this->expenseRequest->id,
            'settlement_id' => $this->settlement->id,
            'folio' => $this->expenseRequest->folio,
            'settlement_status' => $this->settlement->status->value,
        ];
    }
}
