<?php

namespace Tests\Feature;

use App\Enums\ApprovalPolicyDocumentType;
use App\Enums\ApprovalStepMode;
use App\Enums\BudgetLedgerEntryType;
use App\Enums\ExpenseReportDocumentType;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestApprovalReason;
use App\Enums\ExpenseRequestStatus;
use App\Enums\PaymentMethod;
use App\Models\ApprovalPolicy;
use App\Models\ApprovalPolicyStep;
use App\Models\Budget;
use App\Models\BudgetLedgerEntry;
use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Approvals\ExpenseRequestApprovalService;
use App\Services\Payments\RecordExpenseRequestPayment;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExpenseRequestBudgetLedgerTest extends TestCase
{
    use RefreshDatabase;

    private function seedRoles(): void
    {
        $this->seed(RoleSeeder::class);
    }

    private function createTwoStepAndApprovalPolicy(): void
    {
        $coord = Role::query()->where('slug', 'coord_regional')->firstOrFail();
        $conta = Role::query()->where('slug', 'contabilidad')->firstOrFail();

        $policy = ApprovalPolicy::factory()->create([
            'document_type' => ApprovalPolicyDocumentType::ExpenseRequest,
        ]);

        ApprovalPolicyStep::factory()->create([
            'approval_policy_id' => $policy->id,
            'step_order' => 1,
            'approver_type' => 'role',
            'approver_id' => $coord->id,
            'step_mode' => ApprovalStepMode::Sequential,
        ]);
        ApprovalPolicyStep::factory()->create([
            'approval_policy_id' => $policy->id,
            'step_order' => 2,
            'approver_type' => 'role',
            'approver_id' => $conta->id,
            'step_mode' => ApprovalStepMode::Sequential,
        ]);
    }

    public function test_final_approval_writes_commit_ledger_entry(): void
    {
        $this->seedRoles();
        $this->createTwoStepAndApprovalPolicy();

        $requester = User::factory()->forRole('asesor')->create();

        Budget::factory()->forBudgetable('user', $requester->id)->create([
            'period_starts_on' => now()->subYear()->toDateString(),
            'period_ends_on' => now()->addYear()->toDateString(),
            'amount_limit_cents' => 100_000_000,
            'priority' => 1,
        ]);

        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
            'requested_amount_cents' => 50_000,
        ]);

        $service = app(ExpenseRequestApprovalService::class);
        $service->startWorkflow($expense);

        $coordUser = User::factory()->forRole('coord_regional')->create();
        $contaUser = User::factory()->forRole('contabilidad')->create();

        $step1 = $expense->approvals()->where('step_order', 1)->firstOrFail();
        $step2 = $expense->approvals()->where('step_order', 2)->firstOrFail();

        $service->approve($step1, $coordUser);
        $service->approve($step2, $contaUser);

        $expense->refresh();
        $this->assertSame(ExpenseRequestStatus::PendingPayment, $expense->status);

        $this->assertSame(
            1,
            BudgetLedgerEntry::query()->where('entry_type', BudgetLedgerEntryType::Commit)->count(),
        );

        $entry = BudgetLedgerEntry::query()
            ->where('entry_type', BudgetLedgerEntryType::Commit)
            ->firstOrFail();

        $this->assertSame($expense->id, $entry->source_id);
        $this->assertSame('expense_request', $entry->source_type);
        $this->assertSame(50_000, $entry->amount_cents);
    }

    public function test_without_budget_no_commit_row(): void
    {
        $this->seedRoles();
        $this->createTwoStepAndApprovalPolicy();

        $requester = User::factory()->forRole('asesor')->create();

        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
            'requested_amount_cents' => 50_000,
        ]);

        $service = app(ExpenseRequestApprovalService::class);
        $service->startWorkflow($expense);

        $coordUser = User::factory()->forRole('coord_regional')->create();
        $contaUser = User::factory()->forRole('contabilidad')->create();

        $service->approve($expense->approvals()->where('step_order', 1)->firstOrFail(), $coordUser);
        $service->approve($expense->approvals()->where('step_order', 2)->firstOrFail(), $contaUser);

        $this->assertSame(
            0,
            BudgetLedgerEntry::query()->where('entry_type', BudgetLedgerEntryType::Commit)->count(),
        );
    }

    public function test_recording_payment_writes_spend_on_same_budget(): void
    {
        Storage::fake('local');
        $this->seedRoles();
        $this->createTwoStepAndApprovalPolicy();

        $requester = User::factory()->forRole('asesor')->create();

        $budget = Budget::factory()->forBudgetable('user', $requester->id)->create([
            'period_starts_on' => now()->subYear()->toDateString(),
            'period_ends_on' => now()->addYear()->toDateString(),
            'amount_limit_cents' => 100_000_000,
            'priority' => 1,
        ]);

        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
            'requested_amount_cents' => 40_000,
        ]);

        $service = app(ExpenseRequestApprovalService::class);
        $service->startWorkflow($expense);

        $coordUser = User::factory()->forRole('coord_regional')->create();
        $contaUser = User::factory()->forRole('contabilidad')->create();

        $service->approve($expense->approvals()->where('step_order', 1)->firstOrFail(), $coordUser);
        $service->approve($expense->approvals()->where('step_order', 2)->firstOrFail(), $contaUser);

        $expense->refresh();

        $accounting = User::factory()->forRole('contabilidad')->create();
        $record = app(RecordExpenseRequestPayment::class);
        $file = UploadedFile::fake()->create('evidencia.pdf', 100, 'application/pdf');

        $payment = $record->record(
            $expense,
            $accounting,
            40_000,
            PaymentMethod::Transfer,
            new \DateTimeImmutable('2026-03-20'),
            'TRF-99',
            $file,
        );

        $this->assertSame(
            1,
            BudgetLedgerEntry::query()->where('entry_type', BudgetLedgerEntryType::Spend)->count(),
        );

        $spend = BudgetLedgerEntry::query()
            ->where('entry_type', BudgetLedgerEntryType::Spend)
            ->firstOrFail();

        $this->assertSame($budget->id, $spend->budget_id);
        $this->assertSame($payment->id, $spend->source_id);
        $this->assertSame('payment', $spend->source_type);
        $this->assertSame(40_000, $spend->amount_cents);
    }

    public function test_over_cap_extension_writes_delta_only_commit_entry(): void
    {
        $this->seedRoles();
        $this->createTwoStepAndApprovalPolicy();

        $requester = User::factory()->forRole('asesor')->create();
        $budget = Budget::factory()->forBudgetable('user', $requester->id)->create([
            'period_starts_on' => now()->subYear()->toDateString(),
            'period_ends_on' => now()->addYear()->toDateString(),
            'amount_limit_cents' => 100_000_000,
            'priority' => 1,
        ]);

        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
            'requested_amount_cents' => 50_000,
        ]);

        $service = app(ExpenseRequestApprovalService::class);
        $service->startWorkflow($expense);

        $coordUser = User::factory()->forRole('coord_regional')->create();
        $contaUser = User::factory()->forRole('contabilidad')->create();
        $service->approve($expense->approvals()->where('step_order', 1)->firstOrFail(), $coordUser);
        $service->approve($expense->approvals()->where('step_order', 2)->firstOrFail(), $contaUser);

        $expense->refresh();
        // Seed a single approved receipt that pushes total over the approved cap.
        ExpenseReport::query()->create([
            'expense_request_id' => $expense->id,
            'status' => ExpenseReportStatus::Approved,
            'reported_amount_cents' => 80_000,
            'document_type' => ExpenseReportDocumentType::Recibo,
            'submitted_at' => now(),
        ]);

        $service->requestOverCapExtension($expense);

        $expense->refresh();
        $overCap = $expense->approvals()
            ->where('reason', ExpenseRequestApprovalReason::OverCapExtension)
            ->orderBy('step_order')
            ->get();
        $this->assertGreaterThan(0, $overCap->count());

        foreach ($overCap as $approval) {
            $type = $approval->approver_type->value;
            // First step is coord_regional, second is contabilidad.
            $approver = $approval->step_order - $overCap->first()->step_order === 0 ? $coordUser : $contaUser;
            unset($type);
            $service->approve($approval, $approver);
        }

        $deltaEntries = BudgetLedgerEntry::query()
            ->where('source_type', $expense->getMorphClass())
            ->where('source_id', $expense->getKey())
            ->where('entry_type', BudgetLedgerEntryType::Commit)
            ->where('reason', ExpenseRequestApprovalReason::OverCapExtension->value)
            ->get();

        $this->assertCount(1, $deltaEntries);
        $this->assertSame(30_000, (int) $deltaEntries->first()->amount_cents);
        $this->assertSame($budget->id, $deltaEntries->first()->budget_id);
    }

    public function test_payment_without_commit_does_not_write_spend(): void
    {
        Storage::fake('local');
        $this->seedRoles();

        $requester = User::factory()->create();
        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::PendingPayment,
            'requested_amount_cents' => 100_000,
            'approved_amount_cents' => 100_000,
        ]);

        $accounting = User::factory()->forRole('contabilidad')->create();
        $record = app(RecordExpenseRequestPayment::class);
        $file = UploadedFile::fake()->create('comprobante.pdf', 120, 'application/pdf');

        $record->record(
            $expense,
            $accounting,
            100_000,
            PaymentMethod::Transfer,
            new \DateTimeImmutable('2026-03-20'),
            'TRF-001',
            $file,
        );

        $this->assertSame(
            0,
            BudgetLedgerEntry::query()->where('entry_type', BudgetLedgerEntryType::Spend)->count(),
        );
    }

    public function test_cancelling_approved_unpaid_request_releases_the_commit(): void
    {
        $this->seedRoles();
        $this->createTwoStepAndApprovalPolicy();
        $requester = User::factory()->forRole('asesor')->create();
        Budget::factory()->forBudgetable('user', $requester->id)->create([
            'period_starts_on' => now()->subYear()->toDateString(),
            'period_ends_on' => now()->addYear()->toDateString(),
            'amount_limit_cents' => 100_000_000,
            'priority' => 1,
        ]);
        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
            'requested_amount_cents' => 50_000,
        ]);
        $service = app(ExpenseRequestApprovalService::class);
        $service->startWorkflow($expense);
        $service->approve($expense->approvals()->where('step_order', 1)->firstOrFail(), User::factory()->forRole('coord_regional')->create());
        $service->approve($expense->approvals()->where('step_order', 2)->firstOrFail(), User::factory()->forRole('contabilidad')->create());

        $accounting = User::factory()->forRole('contabilidad')->create();
        $this->actingAs($accounting)
            ->post(route('expense-requests.cancel', $expense), ['note' => 'Ya no se hará el viaje'])
            ->assertRedirect();

        $this->assertSame(ExpenseRequestStatus::Cancelled, $expense->fresh()->status);
        $commit = BudgetLedgerEntry::query()->where('entry_type', BudgetLedgerEntryType::Commit)->firstOrFail();
        $this->assertTrue(BudgetLedgerEntry::query()
            ->where('entry_type', BudgetLedgerEntryType::Reverse)
            ->where('reverses_ledger_entry_id', $commit->id)
            ->where('amount_cents', 50_000)
            ->exists());
    }

    public function test_approver_sees_budget_overrun_warning(): void
    {
        $this->seedRoles();
        $this->createTwoStepAndApprovalPolicy();
        $requester = User::factory()->forRole('asesor')->create();
        Budget::factory()->forBudgetable('user', $requester->id)->create([
            'period_starts_on' => now()->subYear()->toDateString(),
            'period_ends_on' => now()->addYear()->toDateString(),
            'amount_limit_cents' => 30_000,
            'priority' => 1,
        ]);
        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
            'requested_amount_cents' => 50_000,
        ]);
        app(ExpenseRequestApprovalService::class)->startWorkflow($expense);
        $coord = User::factory()->forRole('coord_regional')->create();

        $this->actingAs($coord)
            ->get(route('expense-requests.show', $expense))
            ->assertInertia(fn ($page) => $page
                ->where('budgetCheck.exceeds', true)
                ->where('budgetCheck.available_cents', 30_000)
                ->where('budgetCheck.requested_cents', 50_000));

        // El solicitante no ve el aviso.
        $this->actingAs($requester)
            ->get(route('expense-requests.show', $expense))
            ->assertInertia(fn ($page) => $page->where('budgetCheck', null));
    }
}
