<?php

namespace App\Notifications\ExpenseRequests;

use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Notifications\ExpenseRequests\Concerns\BuildsExpenseRequestMail;
use App\Notifications\ExpenseRequests\Concerns\RespectsMailPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso a contabilidad: una factura ya comprobada cambió de situación en el SAT
 * (se canceló o su emisor entró a la lista 69-B).
 */
class CfdiSatAlertNotification extends Notification implements ShouldQueue
{
    use BuildsExpenseRequestMail, Queueable;
    use RespectsMailPreferences;

    public function __construct(
        public ExpenseRequest $expenseRequest,
        public ExpenseReport $expenseReport,
        public string $reason,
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
            __('Alerta del SAT en una factura comprobada'),
            $this->reason,
            showRequester: true,
        )
            ->line(__('Emisor: :rfc', ['rfc' => (string) $this->expenseReport->cfdi_emisor_rfc]))
            ->line(__('UUID: :uuid', ['uuid' => (string) $this->expenseReport->cfdi_uuid]))
            ->line(__('Si ya se dedujo, hay que revertir sus efectos fiscales con el contador.'));

        return $this->viewRequestAction($mail, $this->expenseRequest);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'expense_request.sat_alert',
            'expense_request_id' => $this->expenseRequest->id,
            'expense_report_id' => $this->expenseReport->id,
            'folio' => $this->expenseRequest->folio,
            'cfdi_uuid' => $this->expenseReport->cfdi_uuid,
            'reason' => $this->reason,
        ];
    }
}
