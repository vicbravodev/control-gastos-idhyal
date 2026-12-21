<?php

namespace Tests\Feature;

use App\Enums\ExpenseRequestStatus;
use App\Models\ExpenseRequest;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PendingInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_accounting_sees_payments_and_requester_sees_what_to_prove(): void
    {
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        $asesor = User::factory()->forRole('asesor')->create();
        $accounting = User::factory()->forRole('contabilidad')->create();

        $toPay = ExpenseRequest::factory()->create([
            'user_id' => $asesor->id,
            'status' => ExpenseRequestStatus::PendingPayment,
            'requested_amount_cents' => 100_000,
            'approved_amount_cents' => 90_000,
        ]);
        $toProve = ExpenseRequest::factory()->create([
            'user_id' => $asesor->id,
            'status' => ExpenseRequestStatus::AwaitingExpenseReport,
        ]);

        $this->actingAs($accounting)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->has('items', 1)
                ->where('items.0.kind', 'pay')
                ->where('items.0.expense_request_id', $toPay->id)
                ->where('items.0.amount_cents', 90_000)
                ->where('inboxCount', 1));

        $this->actingAs($asesor)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('items', 1)
                ->where('items.0.kind', 'report')
                ->where('items.0.expense_request_id', $toProve->id)
                ->has('inFlight', 1));
    }
}
