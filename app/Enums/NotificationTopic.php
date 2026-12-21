<?php

namespace App\Enums;

use App\Notifications\ExpenseRequests as N;

/**
 * Grupos de avisos que cada persona puede apagar por correo. La campana siempre los recibe.
 */
enum NotificationTopic: string
{
    case ToApprove = 'to_approve';
    case MyRequests = 'my_requests';
    case ToPay = 'to_pay';
    case ToReview = 'to_review';
    case MyExpenseReports = 'my_expense_reports';
    case Settlements = 'settlements';
    case Cancellations = 'cancellations';
    case SatAlerts = 'sat_alerts';

    public function label(): string
    {
        return match ($this) {
            self::ToApprove => 'Solicitudes que debo aprobar',
            self::MyRequests => 'Avance de mis solicitudes',
            self::ToPay => 'Solicitudes por pagar',
            self::ToReview => 'Comprobaciones por revisar',
            self::MyExpenseReports => 'Resultado de mis comprobaciones',
            self::Settlements => 'Liquidaciones y recordatorios de saldo',
            self::Cancellations => 'Solicitudes canceladas',
            self::SatAlerts => 'Alertas del SAT en facturas',
        };
    }

    public static function for(object $notification): ?self
    {
        return match ($notification::class) {
            N\ExpenseRequestSubmittedNotification::class,
            N\ExpenseRequestOverCapExtensionRequestedNotification::class => self::ToApprove,
            N\ExpenseRequestApprovalProgressNotification::class,
            N\ExpenseRequestFullyApprovedNotification::class,
            N\ExpenseRequestRejectedNotification::class,
            N\ExpenseRequestOverCapExtensionResolvedNotification::class,
            N\ExpenseRequestPaidNotification::class => self::MyRequests,
            N\ExpenseRequestPendingPaymentNotification::class => self::ToPay,
            N\ExpenseReportSubmittedForReviewNotification::class => self::ToReview,
            N\ExpenseReportApprovedNotification::class,
            N\ExpenseReportRejectedNotification::class => self::MyExpenseReports,
            N\SettlementLiquidatedNotification::class,
            N\SettlementClosedNotification::class,
            N\SettlementPendingReminderNotification::class => self::Settlements,
            N\ExpenseRequestCancelledNotification::class => self::Cancellations,
            N\CfdiSatAlertNotification::class => self::SatAlerts,
            default => null,
        };
    }
}
