<?php

namespace App\Notifications\ExpenseRequests;

use App\Models\ExpenseRequest;
use App\Models\User;
use App\Notifications\ExpenseRequests\Concerns\BuildsExpenseRequestMail;
use App\Notifications\ExpenseRequests\Concerns\RespectsMailPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExpenseRequestFullyApprovedNotification extends Notification implements ShouldQueue
{
    use BuildsExpenseRequestMail;
    use Queueable;
    use RespectsMailPreferences;

    public function __construct(
        public ExpenseRequest $expenseRequest,
        public User $lastApprover,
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
            __('Solicitud aprobada'),
            __('Tu solicitud completó todas las aprobaciones. La última la registró :name. Contabilidad registrará el pago.', ['name' => $this->lastApprover->name]),
        ), $this->expenseRequest);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'expense_request.fully_approved',
            'expense_request_id' => $this->expenseRequest->id,
            'folio' => $this->expenseRequest->folio,
            'last_approver_name' => $this->lastApprover->name,
        ];
    }
}
