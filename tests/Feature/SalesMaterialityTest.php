<?php

namespace Tests\Feature;

use App\Enums\Sat69bSituacion;
use App\Models\Client;
use App\Models\ClientService;
use App\Models\IssuedInvoice;
use App\Models\IssuedInvoiceEvidence;
use App\Models\Sat69bTaxpayer;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CfdiTestFixtures;
use Tests\TestCase;
use ZipArchive;

class SalesMaterialityTest extends TestCase
{
    use CfdiTestFixtures;
    use RefreshDatabase;

    private const OWN_RFC = 'IDH800514B86';

    private const CLIENT_RFC = 'CLI010101AB1';

    private User $accounting;

    protected function setUp(): void
    {
        parent::setUp();
        config(['brand.key' => 'idhyal', 'expense_reports.cfdi.expected_receiver_rfc' => self::OWN_RFC]);
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        Storage::fake('local');
        $this->accounting = User::factory()->forRole('contabilidad')->create();
    }

    private function service(?string $rfc = self::CLIENT_RFC): ClientService
    {
        $client = Client::query()->create(['name' => 'Cliente de prueba', 'rfc' => $rfc, 'created_by_user_id' => $this->accounting->id]);

        return $client->services()->create(['name' => 'Curso de seguridad', 'created_by_user_id' => $this->accounting->id]);
    }

    private function xml(string $emisor = self::OWN_RFC, string $receptor = self::CLIENT_RFC, ?string $uuid = null, int $cents = 1_160_000): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('factura.xml', $this->cfdiXmlForReportedCents($cents, uuid: $uuid, receptorRfc: $receptor, emisorRfc: $emisor));
    }

    public function test_accounting_registers_a_client_a_service_and_an_issued_invoice(): void
    {
        $this->actingAs($this->accounting)
            ->post(route('sales.clients.store'), ['name' => 'Aceros del Norte', 'rfc' => 'adn010101ab1'])
            ->assertRedirect();
        $client = Client::query()->sole();
        $this->assertSame('ADN010101AB1', $client->rfc);

        $this->actingAs($this->accounting)
            ->post(route('sales.services.store', $client), ['name' => 'Capacitación anual', 'starts_on' => '2026-03-01', 'ends_on' => '2026-03-31'])
            ->assertRedirect();
        $service = ClientService::query()->sole();

        $this->actingAs($this->accounting)
            ->post(route('sales.invoices.store', $service), [
                'xml' => $this->xml(receptor: 'ADN010101AB1'),
                'pdf' => UploadedFile::fake()->create('factura.pdf', 50, 'application/pdf'),
            ])
            ->assertSessionHasNoErrors();

        $invoice = IssuedInvoice::query()->sole();
        $this->assertSame(1_160_000, $invoice->total_cents);
        $this->assertSame('ADN010101AB1', $invoice->receptor_rfc);
        $this->assertCount(2, $invoice->attachments);
    }

    public function test_rejects_invoices_not_issued_by_the_company_or_for_another_client(): void
    {
        $service = $this->service();
        $send = fn (UploadedFile $xml) => $this->actingAs($this->accounting)
            ->post(route('sales.invoices.store', $service), ['xml' => $xml]);

        $send($this->xml(emisor: 'STK230120D23'))->assertSessionHasErrors('xml');
        $send($this->xml(receptor: 'OTR010101AB1'))->assertSessionHasErrors('xml');

        $uuid = '11111111-2222-3333-4444-555555555555';
        $send($this->xml(uuid: $uuid))->assertSessionHasNoErrors();
        $send($this->xml(uuid: $uuid))->assertSessionHasErrors('xml');
        $this->assertSame(1, IssuedInvoice::query()->count());
    }

    public function test_client_without_rfc_takes_it_from_the_first_invoice_and_69b_is_checked(): void
    {
        Sat69bTaxpayer::query()->create(['rfc' => self::CLIENT_RFC, 'name' => 'X', 'situation' => Sat69bSituacion::Presunto]);
        $service = $this->service(rfc: null);

        $this->actingAs($this->accounting)
            ->post(route('sales.invoices.store', $service), ['xml' => $this->xml()])
            ->assertSessionHasNoErrors();

        $this->assertSame(self::CLIENT_RFC, $service->client->fresh()->rfc);
        $this->assertSame(Sat69bSituacion::Presunto, IssuedInvoice::query()->sole()->sat_receptor_69b);
    }

    public function test_pdf_only_invoice_needs_folio_date_and_total(): void
    {
        $service = $this->service();
        $pdf = fn () => UploadedFile::fake()->create('factura.pdf', 50, 'application/pdf');

        $this->actingAs($this->accounting)
            ->post(route('sales.invoices.store', $service), ['pdf' => $pdf()])
            ->assertSessionHasErrors(['folio', 'issued_on', 'total_cents']);

        $this->actingAs($this->accounting)
            ->post(route('sales.invoices.store', $service), ['pdf' => $pdf(), 'folio' => 'A-77', 'issued_on' => '2026-03-05', 'total_cents' => 500_000])
            ->assertSessionHasNoErrors();

        $invoice = IssuedInvoice::query()->sole();
        $this->assertNull($invoice->cfdi_uuid);
        $this->assertSame('A-77', $invoice->label());
    }

    public function test_the_invoice_shows_what_is_missing_until_agreement_delivery_and_collection_are_proven(): void
    {
        $service = $this->service();
        $this->actingAs($this->accounting)->post(route('sales.invoices.store', $service), ['xml' => $this->xml()]);
        $invoice = IssuedInvoice::query()->sole();

        $this->actingAs($this->accounting)->get(route('sales.services.show', $service))
            ->assertInertia(fn (Assert $p) => $p->where('invoices.0.missing', ['el acuerdo con el cliente', 'la entrega del servicio', 'el cobro']));

        $file = fn () => UploadedFile::fake()->create('evidencia.pdf', 20, 'application/pdf');
        $this->actingAs($this->accounting)->post(route('sales.invoices.evidence.store', $invoice), ['kind' => 'contrato', 'file' => $file()])->assertSessionHasNoErrors();
        $this->actingAs($this->accounting)->post(route('sales.invoices.evidence.store', $invoice), ['kind' => 'lista_asistencia', 'file' => $file()])->assertSessionHasNoErrors();
        $this->actingAs($this->accounting)->put(route('sales.invoices.update', $invoice), ['collected_on' => now()->toDateString(), 'collected_amount_cents' => 1_160_000, 'payment_reference' => 'SPEI 123'])->assertSessionHasNoErrors();

        $this->actingAs($this->accounting)->get(route('sales.services.show', $service))
            ->assertInertia(fn (Assert $p) => $p->where('invoices.0.missing', [])->has('invoices.0.evidence', 2));
    }

    public function test_removed_evidence_and_invoices_are_kept(): void
    {
        $service = $this->service();
        $this->actingAs($this->accounting)->post(route('sales.invoices.store', $service), ['xml' => $this->xml()]);
        $invoice = IssuedInvoice::query()->sole();
        $this->actingAs($this->accounting)->post(route('sales.invoices.evidence.store', $invoice), ['kind' => 'contrato', 'note' => 'Firmado en papel']);
        $evidence = IssuedInvoiceEvidence::query()->sole();

        $this->actingAs($this->accounting)->delete(route('sales.invoices.evidence.destroy', [$invoice, $evidence]))->assertRedirect();
        $this->assertSoftDeleted($evidence);

        $this->actingAs($this->accounting)->delete(route('sales.invoices.destroy', $invoice))->assertRedirect();
        $this->assertSoftDeleted($invoice);
        $this->assertSame($this->accounting->id, $invoice->fresh()?->deleted_by_user_id ?? IssuedInvoice::withTrashed()->sole()->deleted_by_user_id);
    }

    public function test_dossier_zip_has_summary_invoice_files_and_evidence(): void
    {
        $service = $this->service();
        $this->actingAs($this->accounting)->post(route('sales.invoices.store', $service), [
            'xml' => $this->xml(),
            'pdf' => UploadedFile::fake()->create('Factura A42.pdf', 20, 'application/pdf'),
        ]);
        $invoice = IssuedInvoice::query()->sole();
        $this->actingAs($this->accounting)->post(route('sales.invoices.evidence.store', $invoice), [
            'kind' => 'contrato', 'file' => UploadedFile::fake()->create('contrato.pdf', 20, 'application/pdf'),
        ]);

        $response = $this->actingAs($this->accounting)->get(route('sales.services.dossier', $service))->assertOk();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();

        $this->assertContains('00-resumen.pdf', $names);
        $this->assertContains('01-a-42/factura.xml', $names);
        $this->assertContains('01-a-42/factura-a42.pdf', $names);
        $this->assertContains('01-a-42/evidencia/contrato/contrato.pdf', $names);
    }

    public function test_only_people_with_sales_permissions_and_only_in_idhyal(): void
    {
        $service = $this->service();
        $asesor = User::factory()->forRole('asesor')->create();

        $this->actingAs($asesor)->get(route('sales.clients.index'))->assertForbidden();
        $this->actingAs($asesor)->post(route('sales.clients.store'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->accounting)->get(route('sales.clients.index'))->assertOk();
        $this->actingAs($this->accounting)->get(route('sales.clients.show', $service->client))->assertOk();

        config(['brand.key' => 'conasim']);
        $this->actingAs($this->accounting)->get(route('sales.clients.index'))->assertNotFound();
    }

    public function test_a_client_can_be_picked_from_informes(): void
    {
        config(['services.informes' => ['url' => 'https://informes.test', 'secret' => 'secreto']]);
        Http::fake(['informes.test/gastos/empresas/todas' => Http::response([
            ['id' => 31, 'name' => 'Textiles del Bajío', 'branch' => 'León', 'syndicate_id' => 2],
            ['id' => 32, 'name' => 'Aceros del Norte', 'branch' => null, 'syndicate_id' => 2],
        ])]);

        $this->actingAs($this->accounting)->get(route('sales.clients.index'))
            ->assertInertia(fn (Assert $p) => $p->where('informesEnabled', true)
                ->missing('informes')
                ->reloadOnly('informes', fn (Assert $r) => $r
                    ->where('informes.options.0.name', 'Aceros del Norte')
                    ->where('informes.options.1.name', 'Textiles del Bajío · León')));

        $this->actingAs($this->accounting)->post(route('sales.clients.store'), ['informes_id' => 31])->assertRedirect();
        $client = Client::query()->sole();
        $this->assertSame(31, $client->informes_id);
        $this->assertSame('Textiles del Bajío', $client->name);

        $this->actingAs($this->accounting)->post(route('sales.clients.store'), ['informes_id' => 31])->assertSessionHasErrors('informes_id');
    }
}
