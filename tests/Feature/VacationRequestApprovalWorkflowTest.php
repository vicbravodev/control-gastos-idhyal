<?php

namespace Tests\Feature;

use App\Enums\ApprovalPolicyDocumentType;
use App\Enums\ApprovalStepMode;
use App\Enums\VacationRequestStatus;
use App\Models\ApprovalPolicy;
use App\Models\ApprovalPolicyStep;
use App\Models\Role;
use App\Models\User;
use App\Models\VacationRequest;
use App\Services\Approvals\VacationRequestApprovalService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VacationRequestApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_single_step_approval_marks_vacation_approved(): void
    {
        $this->seed(RoleSeeder::class);

        $secretarioRole = Role::query()->where('slug', 'secretario_general')->firstOrFail();

        $policy = ApprovalPolicy::factory()
            ->forDocumentType(ApprovalPolicyDocumentType::VacationRequest)
            ->create();

        ApprovalPolicyStep::factory()->create([
            'approval_policy_id' => $policy->id,
            'step_order' => 1,
            'approver_type' => 'role',
            'approver_id' => $secretarioRole->id,
            'step_mode' => ApprovalStepMode::Sequential,
        ]);

        $requester = User::factory()->forRole('asesor')->create();
        $vacation = VacationRequest::factory()->submitted()->create([
            'user_id' => $requester->id,
        ]);

        $service = app(VacationRequestApprovalService::class);
        $service->startWorkflow($vacation);

        $vacation->refresh();
        $this->assertSame(VacationRequestStatus::ApprovalInProgress, $vacation->status);

        $secretario = User::factory()->forRole('secretario_general')->create();
        $approval = $vacation->approvals()->where('step_order', 1)->firstOrFail();

        $service->approve($approval, $secretario);

        $vacation->refresh();
        $this->assertSame(VacationRequestStatus::Approved, $vacation->status);
    }

    public function test_secretary_can_act_as_fallback_on_a_coordinator_step(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $policy = ApprovalPolicy::factory()
            ->forDocumentType(ApprovalPolicyDocumentType::VacationRequest)
            ->create();
        ApprovalPolicyStep::factory()->create([
            'approval_policy_id' => $policy->id,
            'step_order' => 1,
            'approver_type' => 'role',
            'approver_id' => Role::query()->where('slug', 'coord_regional')->firstOrFail()->id,
            'step_mode' => ApprovalStepMode::Sequential,
        ]);

        $vacation = VacationRequest::factory()->submitted()->create([
            'user_id' => User::factory()->forRole('asesor')->create()->id,
        ]);
        app(VacationRequestApprovalService::class)->startWorkflow($vacation);
        $approval = $vacation->approvals()->firstOrFail();

        $secretario = User::factory()->forRole('secretario_general')->create();
        $this->assertTrue($secretario->can('approve', $approval));
        $this->assertFalse(User::factory()->forRole('asesor')->create()->can('approve', $approval));
    }
}
