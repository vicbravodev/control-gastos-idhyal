<?php

namespace Tests\Feature;

use App\Enums\EvidenceKind;
use App\Enums\EvidenceProfile;
use App\Enums\ExpenseReportDocumentType;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestStatus;
use App\Models\Attachment;
use App\Models\ExpenseConcept;
use App\Models\ExpenseReport;
use App\Models\ExpenseReportEvidence;
use App\Models\ExpenseRequest;
use App\Models\User;
use App\Services\Materiality\TravelExpenseWarnings;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class MaterialityDossierTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        config(['brand.key' => 'idhyal']);
        Storage::fake('local');
    }

    private function trip(array $attributes = []): ExpenseRequest
    {
        $concept = ExpenseConcept::factory()->create(['evidence_profile' => EvidenceProfile::Viaticos]);

        return ExpenseRequest::factory()->create([
            'expense_concept_id' => $concept->id,
            'status' => ExpenseRequestStatus::ExpenseReportInReview,
            'trip_destination' => 'Oaxaca',
            'trip_starts_on' => '2026-03-10',
            'trip_ends_on' => '2026-03-11',
            'trip_purpose' => 'Capacitación',
            ...$attributes,
        ]);
    }

    private function factura(ExpenseRequest $request, string $clave, int $cents, string $date = '2026-03-10'): ExpenseReport
    {
        return ExpenseReport::factory()->create([
            'expense_request_id' => $request->id,
            'document_type' => ExpenseReportDocumentType::Factura,
            'reported_amount_cents' => $cents,
            'cfdi_uuid' => fake()->uuid(),
            'cfdi_emisor_nombre' => 'Proveedor de prueba',
            'cfdi_fecha' => $date.' 12:00:00',
            'cfdi_conceptos' => [['descripcion' => 'x', 'importe' => $cents / 100, 'clave_prod_serv' => $clave]],
        ]);
    }

    private function recibo(ExpenseRequest $request, int $cents, ExpenseReportStatus $status = ExpenseReportStatus::AccountingReview): ExpenseReport
    {
        return ExpenseReport::factory()->create([
            'expense_request_id' => $request->id,
            'document_type' => ExpenseReportDocumentType::Recibo,
            'reported_amount_cents' => $cents,
            'status' => $status,
        ]);
    }

    public function test_food_without_lodging_or_transport_is_flagged(): void
    {
        $request = $this->trip();
        $this->factura($request, '90101501', 50_000);

        $warnings = TravelExpenseWarnings::for($request);
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('sin factura de hospedaje ni de transporte', $warnings[0]);

        $this->factura($request, '90111800', 150_000);
        $this->assertSame([], TravelExpenseWarnings::for($request->fresh()));
    }

    public function test_food_over_750_per_day_is_flagged(): void
    {
        $request = $this->trip();
        $this->factura($request, '90111800', 150_000);
        $this->factura($request, '90101501', 160_000);

        $warnings = TravelExpenseWarnings::for($request);
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('2 días', $warnings[0]);
        $this->assertStringContainsString('$1,500.00', $warnings[0]);
    }

    public function test_invoice_outside_the_trip_dates_is_flagged(): void
    {
        $request = $this->trip();
        $this->factura($request, '90111800', 150_000, '2026-03-13');
        $this->assertSame([], TravelExpenseWarnings::for($request));

        $this->factura($request, '78111800', 40_000, '2026-02-20');
        $warnings = TravelExpenseWarnings::for($request->fresh());
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('fuera de las fechas del viaje', $warnings[0]);
    }

    public function test_receipts_over_20_percent_and_yearly_cap_are_flagged(): void
    {
        $request = $this->trip();
        $this->factura($request, '90111800', 100_000);
        $this->recibo($request, 50_000);
        $this->recibo($request, 900_000, ExpenseReportStatus::Rejected);

        $warnings = TravelExpenseWarnings::for($request);
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('33 %', $warnings[0]);

        $earlier = $this->trip(['user_id' => $request->user_id, 'trip_starts_on' => '2026-01-05', 'trip_ends_on' => '2026-01-06']);
        $this->recibo($earlier, 1_460_000);

        $warnings = TravelExpenseWarnings::for($request->fresh());
        $this->assertCount(2, $warnings);
        $this->assertStringContainsString('tope anual de $15,000', $warnings[1]);
        $this->assertStringContainsString('$15,100.00', $warnings[1]);
    }

    public function test_other_profiles_and_conasim_get_no_travel_warnings(): void
    {
        $request = $this->trip();
        $this->factura($request, '90101501', 500_000);

        config(['brand.key' => 'conasim']);
        $this->assertSame([], TravelExpenseWarnings::for($request));

        config(['brand.key' => 'idhyal']);
        $request->expenseConcept->update(['evidence_profile' => EvidenceProfile::Bienes]);
        $this->assertSame([], TravelExpenseWarnings::for($request->fresh()));
    }

    public function test_accounting_downloads_the_dossier_with_every_file(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $accounting = User::factory()->forRole('contabilidad')->create();
        $request = $this->trip(['folio' => 'EXP-2026-0007']);
        $report = $this->factura($request, '90111800', 150_000);

        Storage::disk('local')->put('r/factura.pdf', '%PDF factura');
        Attachment::query()->create([
            'attachable_type' => $report->getMorphClass(), 'attachable_id' => $report->id,
            'uploaded_by_user_id' => $accounting->id, 'mime_type' => 'application/pdf', 'size_bytes' => 12, 'disk' => 'local', 'path' => 'r/factura.pdf', 'original_filename' => 'Factura Hotel.pdf',
        ]);
        $evidence = ExpenseReportEvidence::query()->create([
            'expense_report_id' => $report->id, 'kind' => EvidenceKind::Evento, 'note' => 'Agenda del curso',
        ]);
        Storage::disk('local')->put('r/agenda.pdf', '%PDF agenda');
        Attachment::query()->create([
            'attachable_type' => $evidence->getMorphClass(), 'attachable_id' => $evidence->id,
            'uploaded_by_user_id' => $accounting->id, 'mime_type' => 'application/pdf', 'size_bytes' => 12, 'disk' => 'local', 'path' => 'r/agenda.pdf', 'original_filename' => 'agenda.pdf',
        ]);

        $response = $this->actingAs($accounting)->get(route('expense-requests.dossier', $request));
        $response->assertOk();
        $this->assertStringContainsString('expediente-exp-2026-0007.zip', (string) $response->headers->get('content-disposition'));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $this->assertContains('00-resumen.pdf', $names);
        $this->assertContains('03-comprobaciones/01-proveedor-de-prueba/factura-hotel.pdf', $names);
        $this->assertContains('03-comprobaciones/01-proveedor-de-prueba/evidencia/evento/agenda.pdf', $names);
        $this->assertStringStartsWith('%PDF', (string) $zip->getFromName('00-resumen.pdf'));
        $zip->close();
    }

    public function test_requester_cannot_download_the_dossier_and_sees_no_travel_warnings(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $request = $this->trip();
        $this->factura($request, '90101501', 500_000);
        $requester = $request->user;

        $this->actingAs($requester)->get(route('expense-requests.dossier', $request))->assertForbidden();
        $this->actingAs($requester)->get(route('expense-requests.show', $request))
            ->assertInertia(fn (Assert $page) => $page
                ->where('expenseRequest.travel_warnings', [])
                ->where('canDownloadDossier', false));

        $accounting = User::factory()->forRole('contabilidad')->create();
        $this->actingAs($accounting)->get(route('expense-requests.show', $request))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canDownloadDossier', true)
                ->has('expenseRequest.travel_warnings', 2));
    }
}
