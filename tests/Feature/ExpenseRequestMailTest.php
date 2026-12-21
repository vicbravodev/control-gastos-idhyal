<?php

namespace Tests\Feature;

use App\Models\ExpenseRequest;
use App\Models\Payment;
use App\Models\Settlement;
use App\Models\User;
use App\Notifications\ExpenseRequests\ExpenseReportApprovedNotification;
use App\Notifications\ExpenseRequests\ExpenseReportRejectedNotification;
use App\Notifications\ExpenseRequests\ExpenseReportSubmittedForReviewNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestApprovalProgressNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestFullyApprovedNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestOverCapExtensionRequestedNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestOverCapExtensionResolvedNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestPaidNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestPendingPaymentNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestRejectedNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestSubmittedNotification;
use App\Notifications\ExpenseRequests\SettlementClosedNotification;
use App\Notifications\ExpenseRequests\SettlementLiquidatedNotification;
use App\Notifications\ExpenseRequests\SettlementPendingReminderNotification;
use App\Support\Brand;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Tests\TestCase;

class ExpenseRequestMailTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, Notification>
     */
    private function notifications(ExpenseRequest $er, User $actor, Settlement $settlement): array
    {
        $payment = Payment::factory()->create(['expense_request_id' => $er->id, 'amount_cents' => 175_000]);

        return [
            'submitted' => new ExpenseRequestSubmittedNotification($er),
            'progress' => new ExpenseRequestApprovalProgressNotification($er, $actor, ['total_groups' => 2, 'remaining_groups' => 1, 'completed_groups' => 1]),
            'approved' => new ExpenseRequestFullyApprovedNotification($er, $actor),
            'rejected' => new ExpenseRequestRejectedNotification($er, 'Falta detalle'),
            'pending_payment' => new ExpenseRequestPendingPaymentNotification($er),
            'paid' => new ExpenseRequestPaidNotification($er, $payment),
            'over_cap' => new ExpenseRequestOverCapExtensionRequestedNotification($er),
            'over_cap_ok' => new ExpenseRequestOverCapExtensionResolvedNotification($er, true),
            'over_cap_no' => new ExpenseRequestOverCapExtensionResolvedNotification($er, false, 'Sin autorización'),
            'report_review' => new ExpenseReportSubmittedForReviewNotification($er),
            'report_approved' => new ExpenseReportApprovedNotification($er, $settlement),
            'report_rejected' => new ExpenseReportRejectedNotification($er, 'Ilegible'),
            'liquidated' => new SettlementLiquidatedNotification($er, $settlement),
            'closed' => new SettlementClosedNotification($er, $settlement),
            'reminder' => new SettlementPendingReminderNotification($er, $settlement),
        ];
    }

    public function test_expense_request_mails_are_in_spanish_with_folio_and_amount(): void
    {
        $requester = User::factory()->create(['name' => 'Ana Pérez']);
        $er = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'folio' => 'EXP-T-001',
            'requested_amount_cents' => 175_000,
            'approved_amount_cents' => 175_000,
        ]);
        $settlement = (new Settlement)->forceFill(['difference_cents' => 25_000]);

        app('translator')->setLocale($requester->preferredLocale());

        foreach ($this->notifications($er, $requester, $settlement) as $key => $notification) {
            $mail = $notification->toMail($requester);
            $html = (string) $mail->render();

            $this->assertStringStartsWith('EXP-T-001 · ', $mail->subject, $key);
            $this->assertStringContainsString('Hola, Ana Pérez', $html, $key);
            $this->assertStringContainsString('$1,750.00 MXN', preg_replace('/\s+/', ' ', strip_tags($html)), $key);
            $this->assertStringNotContainsString('Hello', $html, $key);
            $this->assertStringNotContainsString('Regards', $html, $key);
            $this->assertStringNotContainsString('centavos', $html, $key);
        }
    }

    public function test_report_approved_explains_the_balance_in_words(): void
    {
        $requester = User::factory()->create();
        $er = ExpenseRequest::factory()->create(['user_id' => $requester->id, 'approved_amount_cents' => 100_000]);

        $owes = (string) (new ExpenseReportApprovedNotification($er, (new Settlement)->forceFill(['difference_cents' => 25_000])))->toMail($requester)->render();
        $refund = (string) (new ExpenseReportApprovedNotification($er, (new Settlement)->forceFill(['difference_cents' => -5_000])))->toMail($requester)->render();

        $this->assertStringContainsString('Debes devolver $250.00 MXN', $owes);
        $this->assertStringContainsString('te reembolsará $50.00 MXN', $refund);
    }

    public function test_mail_layout_uses_the_active_brand(): void
    {
        config(['brand.key' => 'conasim']);
        Brand::apply();

        $requester = User::factory()->create();
        $er = ExpenseRequest::factory()->create(['user_id' => $requester->id]);
        $html = (string) (new ExpenseRequestSubmittedNotification($er))->toMail($requester)->render();

        $brand = Brand::current();
        $this->assertStringContainsString($brand['colors']['bar'], $html);
        $this->assertStringContainsString($brand['colors']['brand'], $html);
        $this->assertStringContainsString('images/logo-conasim.png', $html);
        $this->assertStringNotContainsString('IDHYAL', $html);
    }

    public function test_reset_password_mail_is_in_spanish(): void
    {
        $user = User::factory()->create();
        app('translator')->setLocale($user->preferredLocale());

        $mail = (new ResetPassword('token'))->toMail($user);

        $this->assertSame('Restablece tu contraseña', $mail->subject);
        $this->assertStringContainsString('Restablecer contraseña', (string) $mail->render());
    }
}
