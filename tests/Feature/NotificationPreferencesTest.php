<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\ExpenseRequest;
use App\Models\Region;
use App\Models\User;
use App\Notifications\ExpenseRequests\ExpenseReportSubmittedForReviewNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestRejectedNotification;
use App\Services\ExpenseRequests\ExpenseRequestNotificationDispatcher;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationPreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_turning_off_a_topic_stops_the_mail_but_not_the_bell(): void
    {
        $user = User::factory()->create();
        $notification = new ExpenseRequestRejectedNotification(ExpenseRequest::factory()->create(['user_id' => $user->id]), 'x');

        $this->assertTrue($notification->shouldSend($user, 'mail'));

        $this->actingAs($user)
            ->put(route('notification-preferences.update'), ['mail' => ['my_requests' => false]])
            ->assertRedirect();

        $user->refresh();
        $this->assertFalse($notification->shouldSend($user, 'mail'));
        $this->assertTrue($notification->shouldSend($user, 'database'));
    }

    public function test_unknown_topic_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->put(route('notification-preferences.update'), ['mail' => ['nope' => false]])
            ->assertSessionHasErrors();
    }

    public function test_only_the_permission_can_change_reminder_days(): void
    {
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);

        $this->actingAs(User::factory()->forRole('asesor')->create())
            ->put(route('expense-requests.settlements.reminders.update'), ['days' => [2], 'repeat_days' => 0])
            ->assertForbidden();

        $this->actingAs(User::factory()->forRole('contabilidad')->create())
            ->put(route('expense-requests.settlements.reminders.update'), ['days' => [10, 2], 'repeat_days' => 0])
            ->assertRedirect();

        $this->assertSame([2, 10], AppSetting::settlementReminderDays());
        $this->assertFalse(AppSetting::isSettlementReminderDay(20));
    }

    public function test_expense_report_review_notice_goes_only_to_accounting_that_covers_the_region(): void
    {
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        $norte = Region::query()->create(['code' => 'N', 'name' => 'Norte']);
        $sur = Region::query()->create(['code' => 'S', 'name' => 'Sur']);

        $requester = User::factory()->forRole('asesor')->create(['region_id' => $norte->id]);
        $contaNorte = User::factory()->forRole('contabilidad')->create(['region_id' => $norte->id]);
        $contaSur = User::factory()->forRole('contabilidad')->create(['region_id' => $sur->id]);
        $contaGeneral = User::factory()->forRole('contabilidad')->create();
        $expense = ExpenseRequest::factory()->create(['user_id' => $requester->id]);

        Notification::fake();
        app(ExpenseRequestNotificationDispatcher::class)->notifyAccountingOnExpenseReportSubmitted($expense);

        Notification::assertSentTo([$contaNorte, $contaGeneral], ExpenseReportSubmittedForReviewNotification::class);
        Notification::assertNotSentTo($contaSur, ExpenseReportSubmittedForReviewNotification::class);
    }
}
