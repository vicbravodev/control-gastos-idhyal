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

class ExpenseReportApprovedNotification extends Notification implements ShouldQueue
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
        $balance = match (true) {
            $diff > 0 => __('Debes devolver :amount (pagado menos comprobado).', ['amount' => self::money($diff)]),
            $diff < 0 => __('La empresa te reembolsará :amount (comprobaste de más).', ['amount' => self::money(-$diff)]),
            default => __('Lo comprobado cuadra con lo pagado: no hay saldo pendiente.'),
        };

        $mail = $this->expenseRequestMail(
            $this->expenseRequest, $notifiable,
            __('Comprobación aprobada'),
            __('Contabilidad aprobó tu comprobación de gasto.'),
        );

        return $this->viewRequestAction($mail->line($balance), $this->expenseRequest);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'expense_request.expense_report_approved',
            'expense_request_id' => $this->expenseRequest->id,
            'settlement_id' => $this->settlement->id,
            'difference_cents' => $this->settlement->difference_cents,
            'folio' => $this->expenseRequest->folio,
        ];
    }
}
