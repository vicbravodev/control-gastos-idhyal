<?php

namespace App\Notifications\ExpenseRequests;

use App\Models\ExpenseRequest;
use App\Notifications\ExpenseRequests\Concerns\BuildsExpenseRequestMail;
use App\Notifications\ExpenseRequests\Concerns\RespectsMailPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExpenseRequestOverCapExtensionResolvedNotification extends Notification implements ShouldQueue
{
    use BuildsExpenseRequestMail;
    use Queueable;
    use RespectsMailPreferences;

    public function __construct(
        public ExpenseRequest $expenseRequest,
        public bool $approved,
        public ?string $note = null,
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
            $this->approved ? __('Re-autorización aprobada') : __('Re-autorización rechazada'),
            $this->approved
                ? __('Se autorizó el excedente de tu comprobación sobre el monto aprobado.')
                : __('No se autorizó el excedente de tu comprobación sobre el monto aprobado.'),
        );

        if (! $this->approved && $this->note !== null) {
            $mail->line(__('Motivo: :note', ['note' => $this->note]));
        }

        return $this->viewRequestAction($mail, $this->expenseRequest);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->approved
                ? 'expense_request.over_cap_extension_approved'
                : 'expense_request.over_cap_extension_rejected',
            'expense_request_id' => $this->expenseRequest->id,
            'folio' => $this->expenseRequest->folio,
            'note' => $this->note,
        ];
    }
}
