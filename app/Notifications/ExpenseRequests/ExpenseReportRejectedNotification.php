<?php

namespace App\Notifications\ExpenseRequests;

use App\Models\ExpenseRequest;
use App\Notifications\ExpenseRequests\Concerns\BuildsExpenseRequestMail;
use App\Notifications\ExpenseRequests\Concerns\RespectsMailPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExpenseReportRejectedNotification extends Notification implements ShouldQueue
{
    use BuildsExpenseRequestMail;
    use Queueable;
    use RespectsMailPreferences;

    public function __construct(
        public ExpenseRequest $expenseRequest,
        public string $note,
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
            __('Comprobación rechazada'),
            __('Contabilidad rechazó tu comprobación. Corrígela y vuelve a enviarla.'),
        );

        return $this->viewRequestAction($mail->line(__('Motivo: :note', ['note' => $this->note])), $this->expenseRequest);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'expense_request.expense_report_rejected',
            'expense_request_id' => $this->expenseRequest->id,
            'folio' => $this->expenseRequest->folio,
            'note' => $this->note,
        ];
    }
}
