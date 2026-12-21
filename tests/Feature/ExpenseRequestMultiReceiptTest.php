<?php

namespace Tests\Feature;

use App\Enums\ApprovalInstanceStatus;
use App\Enums\ApprovalPolicyDocumentType;
use App\Enums\ApprovalStepMode;
use App\Enums\BudgetLedgerEntryType;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestApprovalReason;
use App\Enums\ExpenseRequestStatus;
use App\Models\ApprovalPolicy;
use App\Models\ApprovalPolicyStep;
use App\Models\AppSetting;
use App\Models\Budget;
use App\Models\BudgetLedgerEntry;
use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Models\Payment;
use App\Models\Role;
use App\Models\Settlement;
use App\Models\User;
use App\Notifications\ExpenseRequests\ExpenseRequestOverCapExtensionRequestedNotification;
use App\Notifications\ExpenseRequests\ExpenseRequestOverCapExtensionResolvedNotification;
use App\Services\Approvals\ExpenseRequestApprovalService;
use App\Services\ExpenseReports\ApproveExpenseReport;
use App\Services\ExpenseReports\RejectExpenseReport;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Support\CfdiTestFixtures;
use Tests\TestCase;

class ExpenseRequestMultiReceiptTest extends TestCase
{
    use CfdiTestFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    /**
     * Build a request that is past payment and ready to receive receipts.
     *
     * @return array{0: User, 1: User, 2: ExpenseRequest}
     */
    private function awaitingReportSetup(int $approvedCents = 30_000_000): array
    {
        $requester = User::factory()->create();
        $accounting = User::factory()->forRole('contabilidad')->create();
        $expenseRequest = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::AwaitingExpenseReport,
            'requested_amount_cents' => $approvedCents,
            'approved_amount_cents' => $approvedCents,
            'folio' => 'MR-'.uniqid(),
        ]);
        Payment::factory()->create([
            'expense_request_id' => $expenseRequest->id,
            'recorded_by_user_id' => $accounting->id,
            'amount_cents' => $approvedCents,
        ]);

        return [$requester, $accounting, $expenseRequest];
    }

    private function submitReceipt(User $requester, ExpenseRequest $expenseRequest, int $cents, ?string $label = null, ?string $uuid = null): ExpenseReport
    {
        $pdf = UploadedFile::fake()->create('c.pdf', 100, 'application/pdf');
        $xml = UploadedFile::fake()->createWithContent('c.xml', $this->cfdiXmlForReportedCents($cents, $uuid));

        $payload = [
            'reported_amount_cents' => $cents,
            'document_type' => 'factura',
            'pdf' => $pdf,
            'xml' => $xml,
        ];
        if ($label !== null) {
            $payload['label'] = $label;
        }

        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.store', $expenseRequest), $payload)
            ->assertRedirect(route('expense-requests.show', $expenseRequest));

        return ExpenseReport::query()
            ->where('expense_request_id', $expenseRequest->id)
            ->orderByDesc('id')
            ->firstOrFail();
    }

    private function finishReporting(User $requester, ExpenseRequest $expenseRequest): void
    {
        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.finish', $expenseRequest))
            ->assertRedirect(route('expense-requests.show', $expenseRequest))
            ->assertSessionHasNoErrors();
    }

    public function test_can_attach_multiple_receipts_under_one_request(): void
    {
        Storage::fake('local');
        Notification::fake();
        [$requester, , $expenseRequest] = $this->awaitingReportSetup(30_000_000);

        $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Hotel');
        $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Vuelo');
        $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Viáticos');
        $this->finishReporting($requester, $expenseRequest);

        $expenseRequest->refresh();
        $this->assertSame(3, $expenseRequest->expenseReports()->count());
        $this->assertSame(30_000_000, (int) $expenseRequest->expenseReports()->sum('reported_amount_cents'));
        $this->assertSame(ExpenseRequestStatus::ExpenseReportInReview, $expenseRequest->status);
    }

    public function test_over_cap_triggers_extra_approval(): void
    {
        Storage::fake('local');
        Notification::fake();

        $this->createOneStepPolicy('contabilidad');

        $requester = User::factory()->forRole('asesor')->create();
        $accounting = User::factory()->forRole('contabilidad')->create();

        Budget::factory()->forBudgetable('user', $requester->id)->create([
            'period_starts_on' => now()->subYear()->toDateString(),
            'period_ends_on' => now()->addYear()->toDateString(),
            'amount_limit_cents' => 100_000_000,
            'priority' => 1,
        ]);

        $expenseRequest = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::AwaitingExpenseReport,
            'requested_amount_cents' => 30_000_000,
            'approved_amount_cents' => 30_000_000,
            'folio' => 'MR-OC-'.uniqid(),
        ]);
        Payment::factory()->create([
            'expense_request_id' => $expenseRequest->id,
            'recorded_by_user_id' => $accounting->id,
            'amount_cents' => 30_000_000,
        ]);

        // Pre-existing initial commit ledger entry.
        $budget = Budget::query()->firstOrFail();
        BudgetLedgerEntry::query()->create([
            'budget_id' => $budget->id,
            'entry_type' => BudgetLedgerEntryType::Commit,
            'amount_cents' => 30_000_000,
            'reason' => ExpenseRequestApprovalReason::Initial->value,
            'source_type' => $expenseRequest->getMorphClass(),
            'source_id' => $expenseRequest->getKey(),
        ]);

        $this->submitReceipt($requester, $expenseRequest, 20_000_000, 'Hotel');
        $this->submitReceipt($requester, $expenseRequest, 15_000_000, 'Vuelo');
        $this->finishReporting($requester, $expenseRequest);

        $expenseRequest->refresh();
        $overCap = $expenseRequest->approvals()
            ->where('reason', ExpenseRequestApprovalReason::OverCapExtension)
            ->get();
        $this->assertCount(1, $overCap, 'Expected one over-cap approval row from the one-step policy.');
        $this->assertSame(ApprovalInstanceStatus::Pending, $overCap->first()->status);

        // Approve the over-cap chain
        app(ExpenseRequestApprovalService::class)
            ->approve($overCap->first(), $accounting);

        // A second ledger entry with reason=over_cap_extension and only the delta should appear.
        $deltaEntries = BudgetLedgerEntry::query()
            ->where('source_type', $expenseRequest->getMorphClass())
            ->where('source_id', $expenseRequest->getKey())
            ->where('entry_type', BudgetLedgerEntryType::Commit)
            ->where('reason', ExpenseRequestApprovalReason::OverCapExtension->value)
            ->get();
        $this->assertCount(1, $deltaEntries);
        $this->assertSame(5_000_000, (int) $deltaEntries->first()->amount_cents);
    }

    public function test_per_receipt_validation_independent(): void
    {
        Storage::fake('local');
        Notification::fake();
        [$requester, $accounting, $expenseRequest] = $this->awaitingReportSetup(30_000_000);

        $hotel = $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Hotel');
        $vuelo = $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Vuelo');
        $this->finishReporting($requester, $expenseRequest);

        // Approve hotel
        $this->actingAs($accounting)
            ->post(route('expense-requests.expense-reports.approve', [
                'expenseRequest' => $expenseRequest->id,
                'expenseReport' => $hotel->id,
            ]), ['note' => 'OK'])
            ->assertRedirect();

        // Reject vuelo
        $this->actingAs($accounting)
            ->post(route('expense-requests.expense-reports.reject', [
                'expenseRequest' => $expenseRequest->id,
                'expenseReport' => $vuelo->id,
            ]), ['note' => 'Factura ilegible'])
            ->assertRedirect();

        $hotel->refresh();
        $vuelo->refresh();
        $expenseRequest->refresh();

        $this->assertSame(ExpenseReportStatus::Approved, $hotel->status);
        $this->assertSame(ExpenseReportStatus::Rejected, $vuelo->status);
        // Todo revisado y algo rechazado: vuelve al solicitante, sin liquidación.
        $this->assertSame(ExpenseRequestStatus::ExpenseReportRejected, $expenseRequest->status);
        $this->assertNull($expenseRequest->settlement);
    }

    public function test_settlement_created_only_when_all_validated_and_over_cap_cleared(): void
    {
        Storage::fake('local');
        Notification::fake();
        [$requester, $accounting, $expenseRequest] = $this->awaitingReportSetup(30_000_000);

        $hotel = $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Hotel');
        $vuelo = $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Vuelo');
        $viaticos = $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Viáticos');
        $this->finishReporting($requester, $expenseRequest);

        // Approve first two — settlement should not appear yet.
        $this->actingAs($accounting)
            ->post(route('expense-requests.expense-reports.approve', [
                'expenseRequest' => $expenseRequest->id,
                'expenseReport' => $hotel->id,
            ]))
            ->assertRedirect();
        $this->actingAs($accounting)
            ->post(route('expense-requests.expense-reports.approve', [
                'expenseRequest' => $expenseRequest->id,
                'expenseReport' => $vuelo->id,
            ]))
            ->assertRedirect();

        $this->assertNull(Settlement::query()->first());

        // Approve last — now settlement appears.
        $this->actingAs($accounting)
            ->post(route('expense-requests.expense-reports.approve', [
                'expenseRequest' => $expenseRequest->id,
                'expenseReport' => $viaticos->id,
            ]))
            ->assertRedirect();

        $expenseRequest->refresh();
        $settlement = Settlement::query()->firstOrFail();
        $this->assertSame($expenseRequest->id, $settlement->expense_request_id);
        $this->assertSame(0, $settlement->difference_cents);
        $this->assertSame(ExpenseRequestStatus::Closed, $expenseRequest->status);
    }

    public function test_duplicate_cfdi_uuid_across_receipts_rejected(): void
    {
        Storage::fake('local');
        Notification::fake();
        [$requester, , $expenseRequest] = $this->awaitingReportSetup(30_000_000);

        $uuid = '00000000-0000-4000-A000-000000000077';

        $pdf1 = UploadedFile::fake()->create('a.pdf', 100, 'application/pdf');
        $xml1 = UploadedFile::fake()->createWithContent('a.xml', $this->cfdiXmlForReportedCents(10_000_000, uuid: $uuid));
        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.store', $expenseRequest), [
                'reported_amount_cents' => 10_000_000,
                'document_type' => 'factura',
                'pdf' => $pdf1,
                'xml' => $xml1,
                'label' => 'Hotel',
            ])
            ->assertRedirect(route('expense-requests.show', $expenseRequest));

        $pdf2 = UploadedFile::fake()->create('b.pdf', 100, 'application/pdf');
        $xml2 = UploadedFile::fake()->createWithContent('b.xml', $this->cfdiXmlForReportedCents(10_000_000, uuid: $uuid));
        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.store', $expenseRequest), [
                'reported_amount_cents' => 10_000_000,
                'document_type' => 'factura',
                'pdf' => $pdf2,
                'xml' => $xml2,
                'label' => 'Vuelo',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('expense_report');

        $this->assertSame(1, $expenseRequest->expenseReports()->count());
    }

    public function test_over_cap_notifies_first_step_approvers_and_appears_in_pending_tray(): void
    {
        Storage::fake('local');
        Notification::fake();

        $this->createOneStepPolicy('contabilidad');

        $requester = User::factory()->forRole('asesor')->create();
        $accounting = User::factory()->forRole('contabilidad')->create();

        $expenseRequest = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::AwaitingExpenseReport,
            'requested_amount_cents' => 20_000,
            'approved_amount_cents' => 20_000,
            'folio' => 'MR-OC-NOTIF-'.uniqid(),
        ]);
        Payment::factory()->create([
            'expense_request_id' => $expenseRequest->id,
            'recorded_by_user_id' => $accounting->id,
            'amount_cents' => 20_000,
        ]);

        $this->submitReceipt($requester, $expenseRequest, 32_000, 'Gas');
        $this->finishReporting($requester, $expenseRequest);

        $expenseRequest->refresh();
        $this->assertSame(ExpenseRequestStatus::ExpenseReportInReview, $expenseRequest->status);

        Notification::assertSentTo(
            $accounting,
            ExpenseRequestOverCapExtensionRequestedNotification::class,
            fn ($n) => $n->expenseRequest->id === $expenseRequest->id,
        );

        $this->actingAs($accounting)
            ->get(route('expense-requests.approvals.pending'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('expense-requests/approvals/pending')
                ->has('items', 1)
                ->where('items.0.expense_request_id', $expenseRequest->id));
    }

    public function test_uploads_stay_with_requester_until_finished(): void
    {
        Storage::fake('local');
        Notification::fake();
        [$requester, $accounting, $expenseRequest] = $this->awaitingReportSetup(30_000_000);

        $hotel = $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Hotel');

        $this->assertSame(ExpenseReportStatus::Submitted, $hotel->status);
        $this->assertSame(ExpenseRequestStatus::AwaitingExpenseReport, $expenseRequest->fresh()->status);
        $this->actingAs($accounting)
            ->get(route('expense-requests.expense-reports.pending-review'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('expenseReports.data', 0));
        Notification::assertNothingSentTo($accounting);

        $this->finishReporting($requester, $expenseRequest);

        $this->assertSame(ExpenseReportStatus::AccountingReview, $hotel->fresh()->status);
        $this->assertSame(ExpenseRequestStatus::ExpenseReportInReview, $expenseRequest->fresh()->status);

        // En revisión ya no se cargan facturas.
        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.store', $expenseRequest), [
                'reported_amount_cents' => 100,
                'document_type' => 'recibo',
                'pdf' => UploadedFile::fake()->create('r.pdf', 10, 'application/pdf'),
            ])
            ->assertForbidden();
    }

    public function test_requester_can_drop_a_rejected_receipt_and_close(): void
    {
        Storage::fake('local');
        Notification::fake();
        [$requester, $accounting, $expenseRequest] = $this->awaitingReportSetup(30_000_000);

        $hotel = $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Hotel');
        $vuelo = $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Vuelo');
        $this->finishReporting($requester, $expenseRequest);
        app(ApproveExpenseReport::class)->approve($expenseRequest->fresh(), $hotel->fresh(), $accounting, null);
        app(RejectExpenseReport::class)->reject($expenseRequest->fresh(), $vuelo->fresh(), $accounting, 'No es deducible');

        $this->actingAs($requester)
            ->delete(route('expense-requests.expense-reports.destroy', [$expenseRequest, $hotel]))
            ->assertSessionHasErrors('expense_report');
        $this->actingAs($requester)
            ->delete(route('expense-requests.expense-reports.destroy', [$expenseRequest, $vuelo]))
            ->assertSessionHasNoErrors();
        $this->finishReporting($requester, $expenseRequest);

        $settlement = $expenseRequest->fresh()->settlement;
        $this->assertNotNull($settlement);
        $this->assertSame(10_000_000, $settlement->reported_amount_cents);
        $this->assertSame(20_000_000, $settlement->difference_cents);
    }

    public function test_excess_within_tolerance_skips_extra_approval(): void
    {
        Storage::fake('local');
        Notification::fake();
        $this->createOneStepPolicy('contabilidad');
        AppSetting::put(AppSetting::OVER_CAP_TOLERANCE_PERCENT, '10');
        [$requester, $accounting, $expenseRequest] = $this->awaitingReportSetup(10_000_000);

        $receipt = $this->submitReceipt($requester, $expenseRequest, 11_000_000, 'Hotel');
        $this->finishReporting($requester, $expenseRequest);

        $this->assertSame(0, $expenseRequest->approvals()->where('reason', ExpenseRequestApprovalReason::OverCapExtension)->count());
        app(ApproveExpenseReport::class)->approve($expenseRequest->fresh(), $receipt->fresh(), $accounting, null);
        $this->assertSame(-1_000_000, $expenseRequest->fresh()->settlement->difference_cents);
    }

    public function test_refused_extension_settles_up_to_the_approved_amount(): void
    {
        Storage::fake('local');
        Notification::fake();
        $this->createOneStepPolicy('contabilidad');
        AppSetting::put(AppSetting::OVER_CAP_TOLERANCE_PERCENT, '10');
        [$requester, $accounting, $expenseRequest] = $this->awaitingReportSetup(10_000_000);

        $receipt = $this->submitReceipt($requester, $expenseRequest, 12_000_000, 'Hotel');
        $this->finishReporting($requester, $expenseRequest);
        app(ApproveExpenseReport::class)->approve($expenseRequest->fresh(), $receipt->fresh(), $accounting, null);
        $this->assertNull($expenseRequest->fresh()->settlement);

        $extension = $expenseRequest->approvals()->where('reason', ExpenseRequestApprovalReason::OverCapExtension)->firstOrFail();
        $approver = User::factory()->forRole('contabilidad')->create();
        app(ExpenseRequestApprovalService::class)->reject($extension, $approver, 'Sin autorización previa');

        Notification::assertSentTo(
            $requester,
            ExpenseRequestOverCapExtensionResolvedNotification::class,
            fn ($n) => $n->approved === false && $n->note === 'Sin autorización previa',
        );

        $settlement = $expenseRequest->fresh()->settlement;
        $this->assertSame(10_000_000, $settlement->reported_amount_cents);
        $this->assertSame(0, $settlement->difference_cents);
    }

    public function test_excess_beyond_the_one_extension_is_not_settled(): void
    {
        Storage::fake('local');
        Notification::fake();
        $this->createOneStepPolicy('contabilidad');
        [$requester, $accounting, $expenseRequest] = $this->awaitingReportSetup(10_000_000);

        $hotel = $this->submitReceipt($requester, $expenseRequest, 12_000_000, 'Hotel');
        $this->finishReporting($requester, $expenseRequest);
        $extension = $expenseRequest->approvals()->where('reason', ExpenseRequestApprovalReason::OverCapExtension)->firstOrFail();
        app(ExpenseRequestApprovalService::class)->approve($extension, User::factory()->forRole('contabilidad')->create());
        $this->assertSame(2_000_000, (int) $expenseRequest->fresh()->over_cap_approved_cents);
        Notification::assertSentTo(
            $requester,
            ExpenseRequestOverCapExtensionResolvedNotification::class,
            fn ($n) => $n->approved === true,
        );

        app(RejectExpenseReport::class)->reject($expenseRequest->fresh(), $hotel->fresh(), $accounting, 'Ilegible');
        $this->actingAs($requester)->delete(route('expense-requests.expense-reports.destroy', [$expenseRequest, $hotel]));
        $this->submitReceipt($requester, $expenseRequest, 13_000_000, 'Hotel');

        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.finish', $expenseRequest))
            ->assertSessionHasErrors('expense_report');
        $this->assertSame(ExpenseRequestStatus::ExpenseReportRejected, $expenseRequest->fresh()->status);
        $this->assertNull($expenseRequest->fresh()->settlement);
    }

    public function test_excess_without_active_policy_cannot_be_sent(): void
    {
        Storage::fake('local');
        Notification::fake();
        [$requester, , $expenseRequest] = $this->awaitingReportSetup(10_000_000);

        $this->submitReceipt($requester, $expenseRequest, 12_000_000, 'Hotel');

        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.finish', $expenseRequest))
            ->assertSessionHasErrors('expense_report');
        $this->assertSame(ExpenseRequestStatus::AwaitingExpenseReport, $expenseRequest->fresh()->status);
    }

    public function test_pending_extension_is_dropped_when_the_excess_goes_away(): void
    {
        Storage::fake('local');
        Notification::fake();
        $this->createOneStepPolicy('contabilidad');
        [$requester, $accounting, $expenseRequest] = $this->awaitingReportSetup(10_000_000);

        $hotel = $this->submitReceipt($requester, $expenseRequest, 6_000_000, 'Hotel');
        $vuelo = $this->submitReceipt($requester, $expenseRequest, 6_000_000, 'Vuelo');
        $this->finishReporting($requester, $expenseRequest);
        app(ApproveExpenseReport::class)->approve($expenseRequest->fresh(), $hotel->fresh(), $accounting, null);
        app(RejectExpenseReport::class)->reject($expenseRequest->fresh(), $vuelo->fresh(), $accounting, 'No va');

        $this->actingAs($requester)->delete(route('expense-requests.expense-reports.destroy', [$expenseRequest, $vuelo]));
        $this->finishReporting($requester, $expenseRequest);

        $this->assertSame(ApprovalInstanceStatus::Skipped, $expenseRequest->approvals()->where('reason', ExpenseRequestApprovalReason::OverCapExtension)->firstOrFail()->status);
        $this->assertSame(6_000_000, $expenseRequest->fresh()->settlement->reported_amount_cents);
    }

    public function test_a_removed_factura_can_be_uploaded_again(): void
    {
        Storage::fake('local');
        Notification::fake();
        [$requester, , $expenseRequest] = $this->awaitingReportSetup(30_000_000);

        $uuid = '11111111-2222-3333-4444-555555555555';
        $first = $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Hotel', $uuid);
        $this->actingAs($requester)->delete(route('expense-requests.expense-reports.destroy', [$expenseRequest, $first]));
        $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Hotel', $uuid);

        $this->assertSame(ExpenseReportStatus::Submitted, $expenseRequest->expenseReports()->latest('id')->first()->status);
    }

    public function test_only_the_owner_removes_receipts_and_only_before_review(): void
    {
        Storage::fake('local');
        Notification::fake();
        [$requester, $accounting, $expenseRequest] = $this->awaitingReportSetup(30_000_000);
        $hotel = $this->submitReceipt($requester, $expenseRequest, 10_000_000, 'Hotel');

        $this->actingAs($accounting)
            ->delete(route('expense-requests.expense-reports.destroy', [$expenseRequest, $hotel]))
            ->assertForbidden();

        $this->finishReporting($requester, $expenseRequest);
        $this->actingAs($requester)
            ->delete(route('expense-requests.expense-reports.destroy', [$expenseRequest, $hotel]))
            ->assertForbidden();

        $this->actingAs(User::factory()->forRole('coord_regional')->create())
            ->put(route('expense-requests.expense-reports.tolerance.update'), ['over_cap_tolerance_percent' => 50])
            ->assertForbidden();
    }

    private function createOneStepPolicy(string $approverRoleSlug): void
    {
        $role = Role::query()->where('slug', $approverRoleSlug)->firstOrFail();

        $policy = ApprovalPolicy::factory()->create([
            'document_type' => ApprovalPolicyDocumentType::ExpenseRequest,
        ]);
        ApprovalPolicyStep::factory()->create([
            'approval_policy_id' => $policy->id,
            'step_order' => 1,
            'approver_type' => 'role',
            'approver_id' => $role->id,
            'step_mode' => ApprovalStepMode::Sequential,
        ]);
    }
}
