<?php

namespace App\Notifications\ExpenseRequests;

use App\Models\ExpenseRequest;
use App\Notifications\ExpenseRequests\Concerns\BuildsExpenseRequestMail;
use App\Notifications\ExpenseRequests\Concerns\RespectsMailPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExpenseRequestOverCapExtensionRequestedNotification extends Notification implements ShouldQueue
{
    use BuildsExpenseRequestMail;
    use Queueable;
    use RespectsMailPreferences;

    public function __construct(public ExpenseRequest $expenseRequest) {}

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
            __('Re-autorización por excedente'),
            __('La comprobación excede el monto aprobado y necesita tu autorización.'),
            showRequester: true,
        );

        return $this->viewRequestAction(
            $mail->line(__('Monto comprobado: :amount', ['amount' => self::money($this->expenseRequest->recognizedReportedCents())])),
            $this->expenseRequest,
            __('Revisar solicitud'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->expenseRequest->loadMissing(['expenseConcept', 'user']);

        return [
            'type' => 'expense_request.over_cap_extension_requested',
            'expense_request_id' => $this->expenseRequest->id,
            'folio' => $this->expenseRequest->folio,
            'concept' => $this->expenseRequest->conceptLabel(),
            'requester_name' => $this->expenseRequest->user?->name,
            'approved_amount_cents' => (int) ($this->expenseRequest->approved_amount_cents ?? 0),
            'reported_amount_cents' => $this->expenseRequest->recognizedReportedCents(),
        ];
    }
}
