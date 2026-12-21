<?php

namespace App\Notifications\ExpenseRequests\Concerns;

use App\Models\ExpenseRequest;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/**
 * Forma común de los correos de una solicitud: folio en el asunto, saludo con nombre
 * y un bloque con folio, concepto, monto y (si aplica) solicitante.
 */
trait BuildsExpenseRequestMail
{
    protected function expenseRequestMail(
        ExpenseRequest $expenseRequest,
        object $notifiable,
        string $subject,
        string $intro,
        bool $showRequester = false,
    ): MailMessage {
        $expenseRequest->loadMissing(['expenseConcept', 'user']);

        $folio = $expenseRequest->folio ?? (string) $expenseRequest->id;

        $rows = [__('Folio') => $folio, __('Concepto') => $expenseRequest->conceptLabel()];
        if ($showRequester) {
            $rows[__('Solicitante')] = $expenseRequest->user?->name ?? '—';
        }
        if ($expenseRequest->approved_amount_cents !== null) {
            $rows[__('Monto aprobado')] = self::money((int) $expenseRequest->approved_amount_cents);
        } else {
            $rows[__('Monto solicitado')] = self::money((int) $expenseRequest->requested_amount_cents);
        }

        $block = collect($rows)
            ->map(fn (string $value, string $label): string => '<strong>'.e($label).':</strong> '.e($value))
            ->implode('<br>');

        $name = isset($notifiable->name) && is_string($notifiable->name) ? $notifiable->name : null;

        return (new MailMessage)
            ->subject($folio.' · '.$subject)
            ->greeting($name !== null ? __('Hola, :name', ['name' => $name]) : __('Hola'))
            ->line($intro)
            ->line(new HtmlString($block));
    }

    protected function viewRequestAction(MailMessage $mail, ExpenseRequest $expenseRequest, ?string $label = null): MailMessage
    {
        return $mail->action($label ?? __('Ver solicitud'), route('expense-requests.show', $expenseRequest));
    }

    protected static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, 2).' MXN';
    }
}
