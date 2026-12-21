<?php

namespace App\Notifications\ExpenseRequests\Concerns;

use App\Models\ExpenseRequest;
use App\Support\DocumentFormat;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/**
 * Forma común de los correos de una solicitud: folio en el asunto, el asunto como título,
 * saludo con nombre y una ficha con el monto, el folio, el concepto y (si aplica) el solicitante.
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
        $name = isset($notifiable->name) && is_string($notifiable->name) ? $notifiable->name : null;

        return (new MailMessage)
            ->subject($folio.' · '.$subject)
            ->greeting($subject)
            ->line(($name !== null ? __('Hola, :name.', ['name' => $name]).' ' : '').$intro)
            ->line(self::requestCard($expenseRequest, $folio, $showRequester));
    }

    protected function viewRequestAction(MailMessage $mail, ExpenseRequest $expenseRequest, ?string $label = null): MailMessage
    {
        return $mail->action($label ?? __('Ver solicitud'), route('expense-requests.show', $expenseRequest));
    }

    protected static function money(int $cents): string
    {
        return DocumentFormat::money($cents).' MXN';
    }

    private static function requestCard(ExpenseRequest $expenseRequest, string $folio, bool $showRequester): HtmlString
    {
        $approved = $expenseRequest->approved_amount_cents !== null;
        $amountLabel = $approved ? __('Monto aprobado') : __('Monto solicitado');
        [$whole, $cents] = explode('.', DocumentFormat::money((int) ($approved ? $expenseRequest->approved_amount_cents : $expenseRequest->requested_amount_cents)));

        $rows = [[__('Folio'), '<span style="font-family: \'IBM Plex Mono\', Menlo, Consolas, monospace; font-size: 13px;">'.e($folio).'</span>']];
        $rows[] = [__('Concepto'), e($expenseRequest->conceptLabel())];
        if ($showRequester) {
            $rows[] = [__('Solicitante'), e($expenseRequest->user?->name ?? '—')];
        }

        $label = 'font-size: 11px; letter-spacing: 0.08em; text-transform: uppercase; color: #646873; font-weight: 600;';
        $cell = 'padding: 8px 0; border-top: 1px solid #E3E1D9; font-size: 14px; vertical-align: top;';

        $html = '<table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="border: 1px solid #E3E1D9; border-top: 3px solid '.e(\App\Support\Brand::current()['colors']['brand']).'; margin: 8px 0 20px;">'
            .'<tr><td style="padding: 16px 20px 6px;" colspan="2"><div style="'.$label.'">'.e($amountLabel).'</div>'
            .'<div style="font-size: 28px; line-height: 1.25; font-weight: 600; color: #17191D;">'.e($whole).'<span style="color: #646873;">.'.e($cents).'</span> <span style="font-size: 13px; font-weight: 400; color: #646873;">MXN</span></div></td></tr>'
            .'<tr><td style="padding: 6px 20px 14px;" colspan="2"><table width="100%" cellpadding="0" cellspacing="0" role="presentation">';
        foreach ($rows as [$k, $v]) {
            $html .= '<tr><td style="'.$cell.' width: 34%; color: #646873;">'.e($k).'</td><td style="'.$cell.' color: #17191D;">'.$v.'</td></tr>';
        }

        return new HtmlString($html.'</table></td></tr></table>');
    }
}
