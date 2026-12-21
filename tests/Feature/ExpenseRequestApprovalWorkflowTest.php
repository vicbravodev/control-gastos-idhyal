<?php

namespace Tests\Feature;

use App\Enums\ApprovalInstanceStatus;
use App\Enums\ApprovalPolicyDocumentType;
use App\Enums\ApprovalStepMode;
use App\Enums\DocumentEventType;
use App\Enums\ExpenseRequestStatus;
use App\Models\ApprovalPolicy;
use App\Models\ApprovalPolicyStep;
use App\Models\DocumentEvent;
use App\Models\ExpenseRequest;
use App\Models\Region;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Services\Approvals\ApprovalTerritory;
use App\Services\Approvals\CanUserActOnApproval;
use App\Services\Approvals\Exceptions\InvalidApprovalStateException;
use App\Services\Approvals\Exceptions\NoActiveApprovalPolicyException;
use App\Services\Approvals\ExpenseRequestApprovalService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseRequestApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function seedRoles(): void
    {
        $this->seed(RoleSeeder::class);
    }

    private function createExpensePolicyWithTwoAndSteps(): ApprovalPolicy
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

        return $policy;
    }

    public function test_start_workflow_throws_when_no_policy_exists(): void
    {
        $this->seedRoles();
        $requester = User::factory()->forRole('asesor')->create();
        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
        ]);

        $this->expectException(NoActiveApprovalPolicyException::class);

        app(ExpenseRequestApprovalService::class)->startWorkflow($expense);
    }

    public function test_two_step_and_chain_reaches_pending_payment(): void
    {
        $this->seedRoles();
        $this->createExpensePolicyWithTwoAndSteps();

        $requester = User::factory()->forRole('asesor')->create();
        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
            'requested_amount_cents' => 99_000,
            'approved_amount_cents' => null,
        ]);

        $service = app(ExpenseRequestApprovalService::class);
        $service->startWorkflow($expense);

        $expense->refresh();
        $this->assertSame(ExpenseRequestStatus::ApprovalInProgress, $expense->status);
        $this->assertCount(2, $expense->approvals);

        $coordUser = User::factory()->forRole('coord_regional')->create();
        $contaUser = User::factory()->forRole('contabilidad')->create();

        $step1 = $expense->approvals()->where('step_order', 1)->firstOrFail();
        $step2 = $expense->approvals()->where('step_order', 2)->firstOrFail();

        $service->approve($step1, $coordUser);
        $expense->refresh();
        $this->assertSame(ExpenseRequestStatus::ApprovalInProgress, $expense->status);

        $service->approve($step2, $contaUser);
        $expense->refresh();
        $this->assertSame(ExpenseRequestStatus::PendingPayment, $expense->status);
        $this->assertSame(99_000, $expense->approved_amount_cents);

        $this->assertTrue(DocumentEvent::query()
            ->where('subject_id', $expense->id)
            ->where('event_type', DocumentEventType::ExpenseRequestChainApproved)
            ->where('actor_user_id', $contaUser->id)
            ->exists());
    }

    public function test_or_group_skips_sibling_pending_step(): void
    {
        $this->seedRoles();
        $coord = Role::query()->where('slug', 'coord_regional')->firstOrFail();
        $sec = Role::query()->where('slug', 'secretario_general')->firstOrFail();
        $conta = Role::query()->where('slug', 'contabilidad')->firstOrFail();

        $policy = ApprovalPolicy::factory()->create([
            'document_type' => ApprovalPolicyDocumentType::ExpenseRequest,
        ]);

        ApprovalPolicyStep::factory()->create([
            'approval_policy_id' => $policy->id,
            'step_order' => 1,
            'approver_type' => 'role',
            'approver_id' => $coord->id,
            'step_mode' => ApprovalStepMode::AnyOf,
        ]);
        ApprovalPolicyStep::factory()->create([
            'approval_policy_id' => $policy->id,
            'step_order' => 2,
            'approver_type' => 'role',
            'approver_id' => $sec->id,
            'step_mode' => ApprovalStepMode::Sequential,
        ]);
        ApprovalPolicyStep::factory()->create([
            'approval_policy_id' => $policy->id,
            'step_order' => 3,
            'approver_type' => 'role',
            'approver_id' => $conta->id,
            'step_mode' => ApprovalStepMode::Sequential,
        ]);

        $requester = User::factory()->forRole('asesor')->create();
        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
        ]);

        $service = app(ExpenseRequestApprovalService::class);
        $service->startWorkflow($expense);

        $coordUser = User::factory()->forRole('coord_regional')->create();
        $step1 = $expense->approvals()->where('step_order', 1)->firstOrFail();
        $service->approve($step1, $coordUser);

        $step2 = $expense->approvals()->where('step_order', 2)->firstOrFail();
        $step2->refresh();
        $this->assertSame('skipped', $step2->status->value);

        $contaUser = User::factory()->forRole('contabilidad')->create();
        $step3 = $expense->approvals()->where('step_order', 3)->firstOrFail();
        $service->approve($step3, $contaUser);

        $expense->refresh();
        $this->assertSame(ExpenseRequestStatus::PendingPayment, $expense->status);

        $this->assertTrue(DocumentEvent::query()
            ->where('subject_id', $expense->id)
            ->where('event_type', DocumentEventType::ExpenseRequestChainApproved)
            ->where('actor_user_id', $contaUser->id)
            ->exists());
    }

    public function test_reject_creates_document_event_and_terminal_status(): void
    {
        $this->seedRoles();
        $this->createExpensePolicyWithTwoAndSteps();

        $requester = User::factory()->forRole('asesor')->create();
        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
        ]);

        $service = app(ExpenseRequestApprovalService::class);
        $service->startWorkflow($expense);

        $coordUser = User::factory()->forRole('coord_regional')->create();
        $step1 = $expense->approvals()->where('step_order', 1)->firstOrFail();

        $service->reject($step1, $coordUser, 'Falta documentación');

        $expense->refresh();
        $this->assertSame(ExpenseRequestStatus::Rejected, $expense->status);

        $this->assertDatabaseHas('document_events', [
            'subject_type' => 'expense_request',
            'subject_id' => $expense->id,
            'event_type' => DocumentEventType::Rejection->value,
            'actor_user_id' => $coordUser->id,
        ]);

        $event = DocumentEvent::query()->where('subject_id', $expense->id)->firstOrFail();
        $this->assertSame('Falta documentación', $event->note);
    }

    public function test_reject_requires_note(): void
    {
        $this->seedRoles();
        $this->createExpensePolicyWithTwoAndSteps();

        $requester = User::factory()->forRole('asesor')->create();
        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
        ]);

        $service = app(ExpenseRequestApprovalService::class);
        $service->startWorkflow($expense);

        $coordUser = User::factory()->forRole('coord_regional')->create();
        $step1 = $expense->approvals()->where('step_order', 1)->firstOrFail();

        $this->expectException(InvalidApprovalStateException::class);

        $service->reject($step1, $coordUser, '   ');
    }

    public function test_cannot_approve_out_of_order_step(): void
    {
        $this->seedRoles();
        $this->createExpensePolicyWithTwoAndSteps();

        $requester = User::factory()->forRole('asesor')->create();
        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
        ]);

        $service = app(ExpenseRequestApprovalService::class);
        $service->startWorkflow($expense);

        $contaUser = User::factory()->forRole('contabilidad')->create();
        $step2 = $expense->approvals()->where('step_order', 2)->firstOrFail();

        $this->expectException(InvalidApprovalStateException::class);

        $service->approve($step2, $contaUser);
    }

    public function test_requester_cannot_approve_own_chain(): void
    {
        $this->seedRoles();
        $coord = Role::query()->where('slug', 'coord_regional')->firstOrFail();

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

        $requester = User::factory()->forRole('coord_regional')->create();
        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
        ]);

        $service = app(ExpenseRequestApprovalService::class);
        $service->startWorkflow($expense);

        $step1 = $expense->approvals()->where('step_order', 1)->firstOrFail();

        $this->expectException(AuthorizationException::class);

        $service->approve($step1, $requester);
    }

    public function test_editing_the_policy_does_not_freeze_requests_in_progress(): void
    {
        $this->seedRoles();
        $policy = $this->createExpensePolicyWithTwoAndSteps();

        $requester = User::factory()->forRole('asesor')->create();
        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
            'requested_amount_cents' => 50_000,
            'approved_amount_cents' => null,
        ]);
        $service = app(ExpenseRequestApprovalService::class);
        $service->startWorkflow($expense);

        // El administrador cambia la política con la solicitud a medio camino.
        $sec = Role::query()->where('slug', 'secretario_general')->firstOrFail();
        $policy->steps()->where('step_order', 2)->update(['approver_id' => $sec->id]);
        ApprovalPolicyStep::factory()->create([
            'approval_policy_id' => $policy->id,
            'step_order' => 3,
            'approver_type' => 'role',
            'approver_id' => $sec->id,
            'step_mode' => ApprovalStepMode::Sequential,
        ]);

        $coordUser = User::factory()->forRole('coord_regional')->create();
        $contaUser = User::factory()->forRole('contabilidad')->create();
        $step1 = $expense->approvals()->where('step_order', 1)->firstOrFail();
        $step2 = $expense->approvals()->where('step_order', 2)->firstOrFail();

        $this->assertTrue($service->isPendingStepActive($step1));
        $service->approve($step1, $coordUser);
        $service->approve($step2->fresh(), $contaUser);

        $this->assertSame(ExpenseRequestStatus::PendingPayment, $expense->fresh()->status);
    }

    public function test_role_approvers_are_limited_to_their_territory(): void
    {
        $this->seedRoles();
        $this->createExpensePolicyWithTwoAndSteps();

        $north = Region::query()->create(['code' => 'N', 'name' => 'Norte']);
        $south = Region::query()->create(['code' => 'S', 'name' => 'Sur']);
        $northA = State::query()->create(['code' => 'NA', 'name' => 'Norte A', 'region_id' => $north->id]);
        $northB = State::query()->create(['code' => 'NB', 'name' => 'Norte B', 'region_id' => $north->id]);

        $requester = User::factory()->forRole('asesor')->create(['region_id' => $north->id, 'state_id' => $northA->id]);
        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
            'requested_amount_cents' => 10_000,
        ]);
        app(ExpenseRequestApprovalService::class)->startWorkflow($expense);
        $step1 = $expense->approvals()->where('step_order', 1)->firstOrFail();
        $step2 = $expense->approvals()->where('step_order', 2)->firstOrFail();

        $coordNorth = User::factory()->forRole('coord_regional')->create(['region_id' => $north->id]);
        $coordSouth = User::factory()->forRole('coord_regional')->create(['region_id' => $south->id]);
        $this->assertTrue($coordNorth->can('approve', $step1));
        $this->assertFalse($coordSouth->can('approve', $step1));

        // Contabilidad, sin territorio, aprueba en todo el país.
        $conta = User::factory()->forRole('contabilidad')->create();
        $this->assertTrue(app(CanUserActOnApproval::class)->check($conta, $step2));

        // Un coordinador estatal solo cubre su estado.
        $this->assertTrue(ApprovalTerritory::covers(
            User::factory()->create(['region_id' => $north->id, 'state_id' => $northA->id]), $step1,
        ));
        $this->assertFalse(ApprovalTerritory::covers(
            User::factory()->create(['region_id' => $north->id, 'state_id' => $northB->id]), $step1,
        ));
    }

    public function test_coordinators_only_see_requests_in_their_territory(): void
    {
        $this->seedRoles();
        $north = Region::query()->create(['code' => 'N', 'name' => 'Norte']);
        $south = Region::query()->create(['code' => 'S', 'name' => 'Sur']);
        $northA = State::query()->create(['code' => 'NA', 'name' => 'Norte A', 'region_id' => $north->id]);
        $southA = State::query()->create(['code' => 'SA', 'name' => 'Sur A', 'region_id' => $south->id]);

        $make = function (State $state): ExpenseRequest {
            $requester = User::factory()->forRole('asesor')->create(['region_id' => $state->region_id, 'state_id' => $state->id]);
            $expense = ExpenseRequest::factory()->create([
                'user_id' => $requester->id,
                'status' => ExpenseRequestStatus::SettlementPending,
                'requested_amount_cents' => 10_000,
            ]);
            \App\Models\Settlement::query()->create([
                'expense_request_id' => $expense->id,
                'status' => \App\Enums\SettlementStatus::PendingUserReturn,
                'basis_amount_cents' => 10_000,
                'reported_amount_cents' => 5_000,
                'difference_cents' => 5_000,
            ]);

            return $expense;
        };
        $inNorth = $make($northA);
        $inSouth = $make($southA);

        $coordNorth = User::factory()->forRole('coord_regional')->create(['region_id' => $north->id]);
        $this->assertTrue($coordNorth->can('view', $inNorth));
        $this->assertFalse($coordNorth->can('view', $inSouth));
        $this->assertTrue(User::factory()->forRole('contabilidad')->create()->can('view', $inSouth));

        $this->actingAs($coordNorth)
            ->get(route('expense-requests.settlements.pending-balances'))
            ->assertInertia(fn ($page) => $page
                ->has('expenseRequests.data', 1)
                ->where('expenseRequests.data.0.id', $inNorth->id));
    }

    public function test_fallback_approver_can_act_on_any_step_but_not_their_own_request(): void
    {
        $this->seedRoles();
        $this->createExpensePolicyWithTwoAndSteps();
        $requester = User::factory()->forRole('asesor')->create();
        $expense = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::Submitted,
            'requested_amount_cents' => 10_000,
        ]);
        app(ExpenseRequestApprovalService::class)->startWorkflow($expense);
        $step1 = $expense->approvals()->where('step_order', 1)->firstOrFail();

        $secretary = User::factory()->forRole('secretario_general')->create();
        $this->assertTrue($secretary->can('approve', $step1));
        app(ExpenseRequestApprovalService::class)->approve($step1, $secretary);
        $this->assertSame(ApprovalInstanceStatus::Approved, $step1->fresh()->status);

        $own = ExpenseRequest::factory()->create([
            'user_id' => $secretary->id,
            'status' => ExpenseRequestStatus::Submitted,
            'requested_amount_cents' => 10_000,
        ]);
        app(ExpenseRequestApprovalService::class)->startWorkflow($own);
        $this->assertFalse($secretary->can('approve', $own->approvals()->where('step_order', 1)->firstOrFail()));
    }
}
