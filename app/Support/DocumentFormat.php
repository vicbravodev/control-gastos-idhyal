<?php

namespace App\Support;

use App\Enums\ApprovalInstanceStatus;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestStatus;
use App\Enums\SettlementStatus;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/**
 * Formatos del design system para PDFs y correos: montos, fechas y tono de los sellos de estado.
 */
final class DocumentFormat
{
    private const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /** "$1,750.00" */
    public static function money(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';

        return $sign.'$'.number_format(abs($cents) / 100, 2);
    }

    /** "$1,750<span class="cents">.00</span>": centavos tenues. */
    public static function moneyHtml(int $cents): HtmlString
    {
        [$whole, $decimals] = explode('.', self::money($cents));

        return new HtmlString(e($whole).'<span class="cents">.'.e($decimals).'</span>');
    }

    /** "17 dic 2026" */
    public static function date(?DateTimeInterface $date): string
    {
        if ($date === null) {
            return '—';
        }
        $date = Carbon::instance($date)->timezone(config('app.timezone'));

        return $date->day.' '.self::MONTHS[$date->month - 1].' '.$date->year;
    }

    /** "17 dic 2026, 10:44" */
    public static function dateTime(?DateTimeInterface $date): string
    {
        if ($date === null) {
            return '—';
        }

        return self::date($date).', '.Carbon::instance($date)->timezone(config('app.timezone'))->format('H:i');
    }

    /**
     * Tono del sello según el mapa de estados del design system.
     *
     * @return 'pending'|'review'|'done'|'danger'|'neutral'
     */
    public static function tone(BackedEnum $status): string
    {
        return match ($status) {
            ExpenseRequestStatus::Submitted, ExpenseRequestStatus::ApprovalInProgress, ExpenseRequestStatus::ExpenseReportInReview,
            ExpenseReportStatus::Submitted, ExpenseReportStatus::AccountingReview,
            SettlementStatus::Calculated => 'review',
            ExpenseRequestStatus::PendingPayment, ExpenseRequestStatus::AwaitingExpenseReport, ExpenseRequestStatus::SettlementPending,
            ExpenseRequestStatus::ExpenseReportRejected,
            SettlementStatus::PendingUserReturn, SettlementStatus::PendingCompanyPayment,
            ApprovalInstanceStatus::Pending => 'pending',
            ExpenseRequestStatus::Approved, ExpenseRequestStatus::Paid, ExpenseRequestStatus::ExpenseReportApproved, ExpenseRequestStatus::Closed,
            ExpenseReportStatus::Approved,
            SettlementStatus::Settled, SettlementStatus::Closed,
            ApprovalInstanceStatus::Approved => 'done',
            ExpenseRequestStatus::Rejected, ExpenseReportStatus::Rejected, ApprovalInstanceStatus::Rejected => 'danger',
            default => 'neutral',
        };
    }
}
