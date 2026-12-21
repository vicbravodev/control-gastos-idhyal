<?php

namespace App\Console\Commands;

use App\Enums\ExpenseRequestStatus;
use App\Enums\SettlementStatus;
use App\Models\AppSetting;
use App\Models\Settlement;
use App\Services\ExpenseRequests\ExpenseRequestNotificationDispatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('settlements:send-pending-reminders')]
#[Description('Recordar saldos pendientes en los días que marca Administración > Reglas (por omisión 3, 7, 14 y luego cada 7).')]
class SendSettlementPendingRemindersCommand extends Command
{
    public function handle(ExpenseRequestNotificationDispatcher $dispatcher): int
    {
        /** @var int $sent */
        $sent = 0;

        $settlements = Settlement::query()
            ->whereIn('status', [
                SettlementStatus::PendingUserReturn,
                SettlementStatus::PendingCompanyPayment,
            ])
            ->with(['expenseRequest.user'])
            ->get();

        foreach ($settlements as $settlement) {
            $expenseRequest = $settlement->expenseRequest;
            if ($expenseRequest === null) {
                continue;
            }

            if ($expenseRequest->status !== ExpenseRequestStatus::SettlementPending) {
                continue;
            }

            $daysPending = (int) $settlement->created_at->startOfDay()->diffInDays(today());
            if (! AppSetting::isSettlementReminderDay($daysPending)) {
                continue;
            }

            $dispatcher->notifySettlementPendingReminders($expenseRequest, $settlement);
            $sent++;
        }

        $this->info(__('Recordatorios enviados: :count', ['count' => (string) $sent]));

        return self::SUCCESS;
    }
}
