<?php

namespace App\Notifications\ExpenseRequests;

use App\Models\ExpenseRequest;
use App\Notifications\ExpenseRequests\Concerns\BuildsExpenseRequestMail;
use App\Notifications\ExpenseRequests\Concerns\RespectsMailPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExpenseRequestSubmittedNotification extends Notification implements ShouldQueue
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
        return $this->viewRequestAction($this->expenseRequestMail(
            $this->expenseRequest, $notifiable,
            __('Solicitud por aprobar'),
            __('Tienes una solicitud de gasto pendiente de tu aprobación.'),
            showRequester: true,
        ), $this->expenseRequest, __('Revisar solicitud'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->expenseRequest->loadMissing('expenseConcept');

        return [
            'type' => 'expense_request.submitted_for_approval',
            'expense_request_id' => $this->expenseRequest->id,
            'folio' => $this->expenseRequest->folio,
            'concept' => $this->expenseRequest->conceptLabel(),
            'requester_name' => $this->expenseRequest->user?->name,
        ];
    }
}
