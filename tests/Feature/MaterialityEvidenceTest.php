<?php

namespace Tests\Feature;

use App\Enums\EvidenceKind;
use App\Enums\EvidenceProfile;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestStatus;
use App\Models\ExpenseConcept;
use App\Models\ExpenseReport;
use App\Models\ExpenseReportEvidence;
use App\Models\ExpenseRequest;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CfdiTestFixtures;
use Tests\TestCase;

class MaterialityEvidenceTest extends TestCase
{
    use CfdiTestFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Notification::fake();
        Storage::fake('local');
        config(['brand.key' => 'idhyal']);
    }

    /**
     * @return array{0: User, 1: User, 2: ExpenseRequest}
     */
    private function paidRequest(EvidenceProfile $profile, int $cents = 50_000): array
    {
        $requester = User::factory()->create();
        $accounting = User::factory()->forRole('contabilidad')->create();
        $concept = ExpenseConcept::factory()->create(['evidence_profile' => $profile]);
        $expenseRequest = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'expense_concept_id' => $concept->id,
            'status' => ExpenseRequestStatus::PendingPayment,
            'requested_amount_cents' => $cents,
            'approved_amount_cents' => $cents,
        ]);

        $this->actingAs($accounting)
            ->post(route('expense-requests.payments.store', $expenseRequest), [
                'amount_cents' => $cents,
                'payment_method' => 'cash',
                'paid_on' => '2026-03-20',
                'evidence' => UploadedFile::fake()->create('pago.pdf', 120, 'application/pdf'),
            ])
            ->assertSessionHasNoErrors();

        return [$requester, $accounting, $expenseRequest->fresh()];
    }

    private function submitFactura(User $requester, ExpenseRequest $expenseRequest, int $cents = 50_000): ExpenseReport
    {
        $this->actingAs($requester)
            ->post(route('expense-requests.expense-report.submit', $expenseRequest), [
                'reported_amount_cents' => $cents,
                'document_type' => 'factura',
                'pdf' => UploadedFile::fake()->create('c.pdf', 100, 'application/pdf'),
                'xml' => UploadedFile::fake()->createWithContent('c.xml', $this->cfdiXmlForReportedCents($cents)),
            ])
            ->assertSessionHasNoErrors();

        return ExpenseReport::query()->where('expense_request_id', $expenseRequest->id)->latest('id')->firstOrFail();
    }

    private function addEvidence(User $user, ExpenseRequest $expenseRequest, ExpenseReport $report, EvidenceKind $kind, bool $file = true, ?string $note = null): TestResponse
    {
        return $this->actingAs($user)->post(
            route('expense-requests.expense-reports.evidence.store', [$expenseRequest, $report]),
            array_filter([
                'kind' => $kind->value,
                'note' => $note,
                'file' => $file ? UploadedFile::fake()->create('evidencia.pdf', 50, 'application/pdf') : null,
            ]),
        );
    }

    public function test_finish_is_blocked_until_required_evidence_is_uploaded(): void
    {
        [$requester, , $expenseRequest] = $this->paidRequest(EvidenceProfile::AltoRiesgo);
        $report = $this->submitFactura($requester, $expenseRequest);

        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.finish', $expenseRequest))
            ->assertSessionHasErrors();
        $this->assertSame(ExpenseReportStatus::Submitted, $report->fresh()->status);

        $this->addEvidence($requester, $expenseRequest, $report, EvidenceKind::Contrato)->assertSessionHasNoErrors();
        $this->addEvidence($requester, $expenseRequest, $report, EvidenceKind::Entregable)->assertSessionHasNoErrors();

        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.finish', $expenseRequest))
            ->assertSessionHasNoErrors();
        $this->assertSame(ExpenseReportStatus::AccountingReview, $report->fresh()->status);
        $this->assertSame(2, ExpenseReportEvidence::query()->where('expense_report_id', $report->id)->count());
    }

    public function test_route_log_accepts_a_note_without_file(): void
    {
        [$requester, , $expenseRequest] = $this->paidRequest(EvidenceProfile::Combustible);
        $report = $this->submitFactura($requester, $expenseRequest);

        $this->addEvidence($requester, $expenseRequest, $report, EvidenceKind::Recorrido, file: false)
            ->assertSessionHasErrors('file');
        $this->addEvidence($requester, $expenseRequest, $report, EvidenceKind::Recorrido, file: false, note: 'Guadalajara a Zapopan, 40 km, visita a escuela')
            ->assertSessionHasNoErrors();

        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.finish', $expenseRequest))
            ->assertSessionHasNoErrors();
    }

    public function test_a_contract_needs_a_file_not_just_a_note(): void
    {
        [$requester, , $expenseRequest] = $this->paidRequest(EvidenceProfile::Arrendamiento);
        $report = $this->submitFactura($requester, $expenseRequest);

        $this->addEvidence($requester, $expenseRequest, $report, EvidenceKind::Contrato, file: false, note: 'Lo traigo después')
            ->assertSessionHasNoErrors();

        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.finish', $expenseRequest))
            ->assertSessionHasErrors();
    }

    public function test_concept_without_profile_does_not_ask_for_evidence(): void
    {
        [$requester, , $expenseRequest] = $this->paidRequest(EvidenceProfile::Ninguno);
        $this->submitFactura($requester, $expenseRequest);

        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.finish', $expenseRequest))
            ->assertSessionHasNoErrors();
    }

    public function test_recibo_requires_a_reason_and_records_it_as_evidence(): void
    {
        [$requester, , $expenseRequest] = $this->paidRequest(EvidenceProfile::Ninguno);
        $send = fn (array $extra) => $this->actingAs($requester)
            ->post(route('expense-requests.expense-report.submit', $expenseRequest), [
                'reported_amount_cents' => 50_000,
                'document_type' => 'recibo',
                'pdf' => UploadedFile::fake()->create('recibo.pdf', 100, 'application/pdf'),
                ...$extra,
            ]);

        $send([])->assertSessionHasErrors('no_cfdi_reason');
        $send(['no_cfdi_reason' => 'Taxi sin facturación'])->assertSessionHasNoErrors();

        $evidence = ExpenseReportEvidence::query()->sole();
        $this->assertSame(EvidenceKind::MotivoSinCfdi, $evidence->kind);
        $this->assertSame('Taxi sin facturación', $evidence->note);
    }

    public function test_conasim_does_not_ask_for_evidence_or_reason(): void
    {
        config(['brand.key' => 'conasim']);
        [$requester, , $expenseRequest] = $this->paidRequest(EvidenceProfile::AltoRiesgo);

        $this->actingAs($requester)
            ->post(route('expense-requests.expense-report.submit', $expenseRequest), [
                'reported_amount_cents' => 50_000,
                'document_type' => 'recibo',
                'pdf' => UploadedFile::fake()->create('recibo.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.finish', $expenseRequest))
            ->assertSessionHasNoErrors();
        $this->assertSame(0, ExpenseReportEvidence::query()->count());
    }

    public function test_approval_is_blocked_when_evidence_is_missing(): void
    {
        [$requester, $accounting, $expenseRequest] = $this->paidRequest(EvidenceProfile::Ninguno);
        $report = $this->submitFactura($requester, $expenseRequest);
        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.finish', $expenseRequest))
            ->assertSessionHasNoErrors();

        // Contabilidad cambia el perfil del concepto después del envío.
        $expenseRequest->expenseConcept->update(['evidence_profile' => EvidenceProfile::Bienes]);

        $this->actingAs($accounting)
            ->post(route('expense-requests.expense-report.approve', $expenseRequest), ['note' => 'OK'])
            ->assertSessionHasErrors();
        $this->assertSame(ExpenseReportStatus::AccountingReview, $report->fresh()->status);
    }

    public function test_only_the_owner_edits_evidence_and_only_before_review(): void
    {
        [$requester, $accounting, $expenseRequest] = $this->paidRequest(EvidenceProfile::Bienes);
        $report = $this->submitFactura($requester, $expenseRequest);

        $this->addEvidence(User::factory()->create(), $expenseRequest, $report, EvidenceKind::Entrega)->assertForbidden();
        $this->addEvidence($accounting, $expenseRequest, $report, EvidenceKind::Entrega)->assertForbidden();

        $this->addEvidence($requester, $expenseRequest, $report, EvidenceKind::Entrega)->assertSessionHasNoErrors();
        $evidence = ExpenseReportEvidence::query()->sole();

        $this->actingAs($accounting)
            ->get(route('expense-requests.expense-reports.evidence.download', [$expenseRequest, $report, $evidence]))
            ->assertForbidden();

        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.finish', $expenseRequest))
            ->assertSessionHasNoErrors();

        $this->actingAs($accounting)
            ->get(route('expense-requests.expense-reports.evidence.download', [$expenseRequest, $report, $evidence]))
            ->assertOk();

        $this->actingAs($requester)
            ->delete(route('expense-requests.expense-reports.evidence.destroy', [$expenseRequest, $report, $evidence]))
            ->assertForbidden();
        $this->addEvidence($requester, $expenseRequest, $report, EvidenceKind::Otro)->assertForbidden();
    }

    public function test_owner_can_delete_evidence_while_editing(): void
    {
        [$requester, , $expenseRequest] = $this->paidRequest(EvidenceProfile::Bienes);
        $report = $this->submitFactura($requester, $expenseRequest);
        $this->addEvidence($requester, $expenseRequest, $report, EvidenceKind::Entrega)->assertSessionHasNoErrors();
        $evidence = ExpenseReportEvidence::query()->with('attachment')->sole();
        $path = $evidence->attachment->path;
        Storage::disk('local')->assertExists($path);

        $this->actingAs($requester)
            ->delete(route('expense-requests.expense-reports.evidence.destroy', [$expenseRequest, $report, $evidence]))
            ->assertRedirect();

        $this->assertSame(0, ExpenseReportEvidence::query()->count());
        $this->assertSoftDeleted($evidence);
        $this->assertSame($requester->id, ExpenseReportEvidence::withTrashed()->find($evidence->id)->deleted_by_user_id);
        // Nada se borra: el adjunto queda marcado con quién lo quitó y el archivo se conserva (CFF).
        $this->assertSoftDeleted($evidence->attachment);
        $this->assertSame($requester->id, $evidence->attachment->fresh()->deleted_by_user_id);
        Storage::disk('local')->assertExists($path);
    }

    public function test_viaticos_request_requires_trip_details(): void
    {
        $requester = User::factory()->forRole('asesor')->create();
        $viaticos = ExpenseConcept::factory()->create(['evidence_profile' => EvidenceProfile::Viaticos, 'is_active' => true]);
        $trip = ['trip_destination', 'trip_starts_on', 'trip_ends_on', 'trip_purpose'];
        $payload = [
            'requested_amount_cents' => 50_000,
            'expense_concept_id' => $viaticos->id,
            'concept_description' => 'Viaje',
            'delivery_method' => 'cash',
        ];

        $this->actingAs($requester)->post(route('expense-requests.store'), $payload)
            ->assertSessionHasErrors($trip);

        $this->actingAs($requester)->post(route('expense-requests.store'), $payload + [
            'trip_destination' => 'Oaxaca',
            'trip_starts_on' => '2026-03-10',
            'trip_ends_on' => '2026-03-09',
            'trip_purpose' => 'Capacitación a docentes',
        ])->assertSessionHasErrors('trip_ends_on');

        $this->actingAs($requester)->post(route('expense-requests.store'), $payload + [
            'trip_destination' => 'Oaxaca',
            'trip_starts_on' => '2026-03-10',
            'trip_ends_on' => '2026-03-12',
            'trip_purpose' => 'Capacitación a docentes',
        ])->assertSessionDoesntHaveErrors($trip);

        config(['brand.key' => 'conasim']);
        $this->actingAs($requester)->post(route('expense-requests.store'), $payload)
            ->assertSessionDoesntHaveErrors($trip);
    }

    public function test_accounting_sets_the_evidence_profile_of_a_concept(): void
    {
        $accounting = User::factory()->forRole('contabilidad')->create();
        $concept = ExpenseConcept::factory()->create();

        $this->actingAs($accounting)
            ->put(route('expense-concepts.update', $concept), [
                'name' => $concept->name,
                'sort_order' => 1,
                'is_active' => true,
                'evidence_profile' => 'alto_riesgo',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(EvidenceProfile::AltoRiesgo, $concept->fresh()->evidence_profile);
    }

    public function test_show_tells_the_requester_what_evidence_is_missing(): void
    {
        [$requester, , $expenseRequest] = $this->paidRequest(EvidenceProfile::Servicios);
        $this->submitFactura($requester, $expenseRequest);

        $this->actingAs($requester)
            ->get(route('expense-requests.show', $expenseRequest))
            ->assertInertia(fn (Assert $page) => $page
                ->where('expenseRequest.expense_reports.0.evidence.enabled', true)
                ->where('expenseRequest.expense_reports.0.evidence.can_edit', true)
                ->where('expenseRequest.expense_reports.0.evidence.missing', [EvidenceKind::Resultado->label()])
                ->where('expenseRequest.expense_reports.0.evidence.slots.0.kind', 'resultado')
                ->where('expenseRequest.expense_reports.0.evidence.slots.1.kind', 'contrato')
                ->where('expenseRequest.expense_reports.0.evidence.slots.1.required', false)
            );
    }
}
