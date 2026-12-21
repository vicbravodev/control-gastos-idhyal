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

class ExpenseRequestCancelledNotification extends Notification implements ShouldQueue
{
    use BuildsExpenseRequestMail, Queueable;
    use RespectsMailPreferences;

    public function __construct(
        public ExpenseRequest $expenseRequest,
        public User $actor,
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
        $mine = $notifiable instanceof User && $notifiable->id === $this->expenseRequest->user_id;

        $mail = $this->expenseRequestMail(
            $this->expenseRequest, $notifiable,
            __('Solicitud cancelada'),
            $mine
                ? __(':name canceló tu solicitud de gasto.', ['name' => $this->actor->name])
                : __(':name canceló esta solicitud. Ya no necesitas hacer nada con ella.', ['name' => $this->actor->name]),
            showRequester: ! $mine,
        );

        return $this->viewRequestAction($mail->line(__('Motivo: :note', ['note' => $this->note])), $this->expenseRequest);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'expense_request.cancelled',
            'expense_request_id' => $this->expenseRequest->id,
            'folio' => $this->expenseRequest->folio,
            'actor_name' => $this->actor->name,
            'note' => $this->note,
        ];
    }
}
