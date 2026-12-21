<?php

namespace Tests\Feature;

use App\Enums\ApprovalPolicyDocumentType;
use App\Enums\ApprovalStepMode;
use App\Enums\ExpenseRequestStatus;
use App\Models\ApprovalPolicy;
use App\Models\ApprovalPolicyStep;
use App\Models\ExpenseRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Approvals\ExpenseRequestApprovalService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Condiciones de monto: un paso con min_amount_cents solo se pide si el monto solicitado pasa de esa cantidad.
 */
class ApprovalPolicyAmountConditionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function policyWithAccountingAbove(int $minCents): void
    {
        $policy = ApprovalPolicy::factory()->create(['document_type' => ApprovalPolicyDocumentType::ExpenseRequest]);
        foreach (['coord_regional' => null, 'contabilidad' => $minCents] as $i => $min) {
            ApprovalPolicyStep::factory()->create([
                'approval_policy_id' => $policy->id,
                'step_order' => $min === null ? 1 : 2,
                'approver_type' => 'role',
                'approver_id' => Role::query()->where('slug', $i)->value('id'),
                'step_mode' => ApprovalStepMode::Sequential,
                'min_amount_cents' => $min,
            ]);
        }
    }

    private function submitted(int $cents): ExpenseRequest
    {
        return ExpenseRequest::factory()->create([
            'user_id' => User::factory()->forRole('asesor')->create()->id,
            'status' => ExpenseRequestStatus::Submitted,
            'requested_amount_cents' => $cents,
            'approved_amount_cents' => null,
        ]);
    }

    public function test_small_request_skips_the_conditioned_step_and_closes_with_the_first(): void
    {
        $this->policyWithAccountingAbove(500_000);
        $expense = $this->submitted(500_000); // igual al tope: no pasa de él

        $service = app(ExpenseRequestApprovalService::class);
        $service->startWorkflow($expense);
        $this->assertCount(1, $expense->approvals()->get());

        $service->approve($expense->approvals()->firstOrFail(), User::factory()->forRole('coord_regional')->create());

        $this->assertSame(ExpenseRequestStatus::PendingPayment, $expense->fresh()->status);
    }

    public function test_large_request_keeps_every_step(): void
    {
        $this->policyWithAccountingAbove(500_000);
        $expense = $this->submitted(500_001);

        app(ExpenseRequestApprovalService::class)->startWorkflow($expense);

        $this->assertSame([1, 2], $expense->approvals()->orderBy('step_order')->pluck('step_order')->all());
    }

    public function test_store_rejects_conditions_that_would_break_the_chain(): void
    {
        $admin = User::factory()->forRole('super_admin')->create();
        $role = Role::query()->where('slug', 'contabilidad')->value('id');
        $step = fn (string $mode, ?int $min = null) => ['approver_type' => 'role', 'approver_id' => $role, 'step_mode' => $mode, 'min_amount_cents' => $min];
        $post = fn (array $steps, string $type = 'expense_request') => $this->actingAs($admin)->post(route('approval-policies.store'), [
            'document_type' => $type, 'name' => 'Montos', 'version' => 1, 'is_active' => true, 'steps' => $steps,
        ]);

        $post([$step('sequential', 1000)])->assertSessionHasErrors('steps.0.min_amount_cents');
        $post([$step('any_of'), $step('sequential', 1000)])->assertSessionHasErrors('steps.1.min_amount_cents');
        $post([$step('sequential'), $step('any_of', 1000), $step('sequential')])->assertSessionHasErrors('steps.1.min_amount_cents');
        $post([$step('sequential'), $step('sequential', 1000)], 'vacation_request')->assertSessionHasErrors('steps.1.min_amount_cents');

        $post([$step('sequential'), $step('sequential', 1000)])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('approval_policy_steps', ['step_order' => 2, 'min_amount_cents' => 1000]);
    }
}
