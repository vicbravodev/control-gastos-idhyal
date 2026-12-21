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

class SettlementLiquidatedNotification extends Notification implements ShouldQueue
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
        return $this->viewRequestAction($this->expenseRequestMail(
            $this->expenseRequest, $notifiable,
            __('Liquidación registrada'),
            __('Contabilidad registró la evidencia de liquidación del saldo de tu solicitud.'),
        ), $this->expenseRequest);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'expense_request.settlement_liquidated',
            'expense_request_id' => $this->expenseRequest->id,
            'settlement_id' => $this->settlement->id,
            'folio' => $this->expenseRequest->folio,
        ];
    }
}
