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

class ExpenseRequestApprovalProgressNotification extends Notification implements ShouldQueue
{
    use BuildsExpenseRequestMail;
    use Queueable;
    use RespectsMailPreferences;

    /**
     * @param  array{total_groups: int, remaining_groups: int, completed_groups: int}|null  $progress
     */
    public function __construct(
        public ExpenseRequest $expenseRequest,
        public User $approver,
        public ?array $progress,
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
            __('Avance de aprobación'),
            __(':name aprobó tu solicitud.', ['name' => $this->approver->name]),
        );

        $remaining = $this->progress['remaining_groups'] ?? null;
        if ($remaining !== null) {
            $mail->line(trans_choice('{1} Falta una aprobación más.|[2,*] Faltan :n aprobaciones más.', (int) $remaining, ['n' => $remaining]));
        }

        return $this->viewRequestAction($mail, $this->expenseRequest);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'expense_request.approval_progress',
            'expense_request_id' => $this->expenseRequest->id,
            'folio' => $this->expenseRequest->folio,
            'approver_name' => $this->approver->name,
            'total_groups' => $this->progress['total_groups'] ?? null,
            'remaining_groups' => $this->progress['remaining_groups'] ?? null,
            'completed_groups' => $this->progress['completed_groups'] ?? null,
        ];
    }
}
