<?php

namespace App\Notifications\ExpenseRequests;

use App\Models\ExpenseRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExpenseRequestPendingPaymentNotification extends Notification implements ShouldQueue
{
    use Queueable;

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
        $this->expenseRequest->loadMissing(['expenseConcept', 'user']);

        $folio = $this->expenseRequest->folio ?? (string) $this->expenseRequest->id;
        $approved = (int) ($this->expenseRequest->approved_amount_cents ?? 0);

        return (new MailMessage)
            ->subject(__('Solicitud de gasto por pagar'))
            ->line(__('Una solicitud completó sus aprobaciones y está lista para registrar el pago.'))
            ->line(__('Folio: :folio', ['folio' => $folio]))
            ->line(__('Solicitante: :name', ['name' => $this->expenseRequest->user?->name ?? '—']))
            ->line(__('Concepto: :concept', ['concept' => $this->expenseRequest->conceptLabel()]))
            ->line(__('Monto aprobado: $:approved', ['approved' => number_format($approved / 100, 2)]))
            ->action(
                __('Ver solicitud'),
                route('expense-requests.show', $this->expenseRequest),
            );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->expenseRequest->loadMissing(['expenseConcept', 'user']);

        return [
            'type' => 'expense_request.pending_payment',
            'expense_request_id' => $this->expenseRequest->id,
            'folio' => $this->expenseRequest->folio,
            'concept' => $this->expenseRequest->conceptLabel(),
            'requester_name' => $this->expenseRequest->user?->name,
            'approved_amount_cents' => (int) ($this->expenseRequest->approved_amount_cents ?? 0),
        ];
    }
}
