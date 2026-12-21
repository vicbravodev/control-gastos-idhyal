<?php

namespace Tests\Feature;

use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestStatus;
use App\Enums\Sat69bSituacion;
use App\Enums\SatCfdiEstado;
use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Models\Payment;
use App\Models\Sat69bTaxpayer;
use App\Models\User;
use App\Notifications\ExpenseRequests\CfdiSatAlertNotification;
use App\Services\Sat\ExpenseReportFiscalWarnings;
use App\Services\Sat\Sat69bListImporter;
use App\Services\Sat\SatCfdiExpression;
use App\Services\Sat\SatCfdiStatusClient;
use App\Services\Sat\SatServiceUnavailableException;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\CfdiTestFixtures;
use Tests\TestCase;

class SatVerificationTest extends TestCase
{
    use CfdiTestFixtures;
    use RefreshDatabase;

    private const CONSULTA_URL = 'https://consultaqr.facturaelectronica.sat.gob.mx/ConsultaCFDIService.svc';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        config()->set('brand.key', 'idhyal');
        config()->set('expense_reports.sat.verify', true);
        config()->set('expense_reports.sat.consulta_url', self::CONSULTA_URL);
        Http::preventStrayRequests();
        $this->registerSatFake();
    }

    private function satResponse(string $estado, string $efos = '200'): string
    {
        return '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body>'
            .'<ConsultaResponse xmlns="http://tempuri.org/">'
            .'<ConsultaResult xmlns:a="http://schemas.datacontract.org/2004/07/Sat.Cfdi.Negocio.ConsultaCfdi.Servicio" '
            .'xmlns:i="http://www.w3.org/2001/XMLSchema-instance">'
            .'<a:CodigoEstatus>S - Comprobante obtenido satisfactoriamente.</a:CodigoEstatus>'
            .'<a:EsCancelable>Cancelable sin aceptación</a:EsCancelable>'
            .'<a:Estado>'.$estado.'</a:Estado>'
            .'<a:EstatusCancelacion/>'
            .'<a:ValidacionEFOS>'.$efos.'</a:ValidacionEFOS>'
            .'</ConsultaResult></ConsultaResponse></s:Body></s:Envelope>';
    }

    /** @var array{estado: string, efos: string}|null null = el SAT no responde */
    private ?array $satReply = null;

    /**
     * Http::fake acumula stubs y gana el primero, así que un solo stub lee la respuesta actual.
     */
    private function fakeSat(string $estado, string $efos = '200'): void
    {
        $this->satReply = ['estado' => $estado, 'efos' => $efos];
    }

    private function satIsDown(): void
    {
        $this->satReply = null;
    }

    private function registerSatFake(): void
    {
        Http::fake([self::CONSULTA_URL => function () {
            if ($this->satReply === null) {
                throw new ConnectionException('timeout');
            }

            return Http::response($this->satResponse($this->satReply['estado'], $this->satReply['efos']));
        }]);
    }

    /**
     * @return array{0: User, 1: User, 2: ExpenseRequest}
     */
    private function pendingReportSetup(int $approvedCents = 50_000): array
    {
        $requester = User::factory()->create();
        $accounting = User::factory()->forRole('contabilidad')->create();
        $expenseRequest = ExpenseRequest::factory()->create([
            'user_id' => $requester->id,
            'status' => ExpenseRequestStatus::AwaitingExpenseReport,
            'requested_amount_cents' => $approvedCents,
            'approved_amount_cents' => $approvedCents,
            'folio' => 'EXP-SAT-1',
        ]);
        Payment::factory()->create([
            'expense_request_id' => $expenseRequest->id,
            'recorded_by_user_id' => $accounting->id,
            'amount_cents' => $approvedCents,
        ]);

        return [$requester, $accounting, $expenseRequest];
    }

    private function submitFactura(User $requester, ExpenseRequest $expenseRequest, string $xml, int $cents = 50_000): TestResponse
    {
        return $this->actingAs($requester)
            ->post(route('expense-requests.expense-report.submit', $expenseRequest), [
                'reported_amount_cents' => $cents,
                'document_type' => 'factura',
                'pdf' => UploadedFile::fake()->create('c.pdf', 100, 'application/pdf'),
                'xml' => UploadedFile::fake()->createWithContent('c.xml', $xml),
            ]);
    }

    public function test_expression_formats_total_like_the_sat_qr(): void
    {
        $this->assertSame('1250.5', SatCfdiExpression::formatTotal('1250.50'));
        $this->assertSame('300.0', SatCfdiExpression::formatTotal('300'));
        $this->assertSame('0.1', SatCfdiExpression::formatTotal('0.10'));
    }

    public function test_client_reads_estado_and_efos(): void
    {
        $client = new SatCfdiStatusClient;

        $vigente = $client->parse($this->satResponse('Vigente'));
        $this->assertSame(SatCfdiEstado::Vigente, $vigente->estado);
        $this->assertFalse($vigente->efos);

        $cancelado = $client->parse($this->satResponse('Cancelado', '100'));
        $this->assertSame(SatCfdiEstado::Cancelado, $cancelado->estado);
        $this->assertTrue($cancelado->efos);

        $this->assertSame(SatCfdiEstado::NoEncontrado, $client->parse($this->satResponse('No Encontrado'))->estado);

        $this->expectException(SatServiceUnavailableException::class);
        $client->parse('<html>error</html>');
    }

    public function test_submit_stores_sat_status_and_sends_the_qr_expression(): void
    {
        $this->fakeSat('Vigente');
        [$requester, , $expenseRequest] = $this->pendingReportSetup();
        $uuid = '00000000-0000-4000-A000-00000000AAAA';

        $this->submitFactura($requester, $expenseRequest, $this->cfdiXmlForReportedCents(50_000, uuid: $uuid))
            ->assertSessionHasNoErrors();

        $report = $expenseRequest->fresh()->expenseReport;
        $this->assertSame(SatCfdiEstado::Vigente, $report->sat_estado);
        $this->assertFalse($report->sat_efos);
        $this->assertNotNull($report->sat_checked_at);

        Http::assertSent(function (Request $request) use ($uuid): bool {
            return str_contains($request->body(), 'id='.$uuid)
                && str_contains($request->body(), '&re=STK230120D23&rr=IDH800514B86&tt=500.0&fe=AbCd1234')
                && $request->hasHeader('SOAPAction');
        });
    }

    public function test_submit_rejects_cancelled_factura(): void
    {
        $this->fakeSat('Cancelado');
        [$requester, , $expenseRequest] = $this->pendingReportSetup();

        $this->submitFactura($requester, $expenseRequest, $this->cfdiXmlForReportedCents(50_000))
            ->assertSessionHasErrors('expense_report');

        $this->assertNull($expenseRequest->fresh()->expenseReport);
    }

    public function test_submit_rejects_emisor_flagged_as_efos_by_the_sat(): void
    {
        $this->fakeSat('Vigente', '100');
        [$requester, , $expenseRequest] = $this->pendingReportSetup();

        $this->submitFactura($requester, $expenseRequest, $this->cfdiXmlForReportedCents(50_000))
            ->assertSessionHasErrors('expense_report');
    }

    public function test_submit_rejects_emisor_definitivo_in_local_69b_list(): void
    {
        $this->fakeSat('Vigente');
        Sat69bTaxpayer::query()->create(['rfc' => 'AAA010101AAA', 'situation' => Sat69bSituacion::Definitivo]);
        [$requester, , $expenseRequest] = $this->pendingReportSetup();

        $this->submitFactura($requester, $expenseRequest, $this->cfdiXmlForReportedCents(50_000, emisorRfc: 'AAA010101AAA'))
            ->assertSessionHasErrors('expense_report');
    }

    public function test_presunto_emisor_is_accepted_with_a_warning(): void
    {
        $this->fakeSat('Vigente');
        Sat69bTaxpayer::query()->create(['rfc' => 'AAA010101AAA', 'situation' => Sat69bSituacion::Presunto]);
        [$requester, , $expenseRequest] = $this->pendingReportSetup();

        $this->submitFactura($requester, $expenseRequest, $this->cfdiXmlForReportedCents(50_000, emisorRfc: 'AAA010101AAA'))
            ->assertSessionHasNoErrors();

        $report = $expenseRequest->fresh()->expenseReport;
        $this->assertSame(Sat69bSituacion::Presunto, $report->sat_emisor_69b);
        $this->assertContains(
            __('El emisor aparece como presunto en la lista 69-B del SAT.'),
            ExpenseReportFiscalWarnings::for($report),
        );
    }

    public function test_sat_outage_does_not_block_and_pending_recheck_fills_it_later(): void
    {
        $this->satIsDown();
        [$requester, , $expenseRequest] = $this->pendingReportSetup();

        $this->submitFactura($requester, $expenseRequest, $this->cfdiXmlForReportedCents(50_000))
            ->assertSessionHasNoErrors();

        $report = $expenseRequest->fresh()->expenseReport;
        $this->assertNull($report->sat_estado);
        $this->assertNull($report->sat_checked_at);

        $this->fakeSat('Vigente');
        $this->artisan('sat:recheck-cfdis', ['--pending' => true])->assertSuccessful();

        $this->assertSame(SatCfdiEstado::Vigente, $report->fresh()->sat_estado);
    }

    public function test_brand_without_sat_verification_never_calls_the_sat(): void
    {
        config()->set('brand.key', 'conasim');
        [$requester, , $expenseRequest] = $this->pendingReportSetup();

        $this->submitFactura($requester, $expenseRequest, $this->cfdiXmlForReportedCents(50_000))
            ->assertSessionHasNoErrors();

        Http::assertNothingSent();
        $this->assertNull($expenseRequest->fresh()->expenseReport->sat_estado);
    }

    public function test_weekly_recheck_alerts_accounting_once_when_a_factura_is_cancelled(): void
    {
        Notification::fake();
        $this->fakeSat('Vigente');
        [$requester, $accounting, $expenseRequest] = $this->pendingReportSetup();
        $this->submitFactura($requester, $expenseRequest, $this->cfdiXmlForReportedCents(50_000))
            ->assertSessionHasNoErrors();
        $expenseRequest->fresh()->expenseReport->update(['status' => ExpenseReportStatus::Approved]);

        $this->fakeSat('Cancelado');
        $this->artisan('sat:recheck-cfdis')->assertSuccessful();
        $this->artisan('sat:recheck-cfdis')->assertSuccessful();

        Notification::assertSentToTimes($accounting, CfdiSatAlertNotification::class, 1);
        $this->assertSame(SatCfdiEstado::Cancelado, $expenseRequest->fresh()->expenseReport->sat_estado);
    }

    public function test_accounting_cannot_approve_a_cancelled_factura(): void
    {
        Notification::fake();
        $this->fakeSat('Vigente');
        [$requester, $accounting, $expenseRequest] = $this->pendingReportSetup();
        $this->submitFactura($requester, $expenseRequest, $this->cfdiXmlForReportedCents(50_000))
            ->assertSessionHasNoErrors();
        $this->actingAs($requester)
            ->post(route('expense-requests.expense-reports.finish', $expenseRequest))
            ->assertSessionHasNoErrors();

        $expenseRequest->fresh()->expenseReport->update(['sat_estado' => SatCfdiEstado::Cancelado]);

        $this->actingAs($accounting)
            ->post(route('expense-requests.expense-report.approve', $expenseRequest), [])
            ->assertSessionHasErrors();

        $this->assertSame(ExpenseReportStatus::AccountingReview, $expenseRequest->fresh()->expenseReport->status);
    }

    public function test_cash_payment_over_2000_is_flagged(): void
    {
        $this->fakeSat('Vigente');
        [$requester, , $expenseRequest] = $this->pendingReportSetup(300_000);

        $this->submitFactura(
            $requester,
            $expenseRequest,
            $this->cfdiXmlForReportedCents(250_000, formaPago: '01'),
            250_000,
        )->assertSessionHasNoErrors();

        $warnings = ExpenseReportFiscalWarnings::for($expenseRequest->fresh()->expenseReport);
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('efectivo', $warnings[0]);
    }

    public function test_only_accounting_sees_fiscal_warnings_on_the_request(): void
    {
        $this->fakeSat('Vigente');
        [$requester, $accounting, $expenseRequest] = $this->pendingReportSetup(300_000);
        $this->submitFactura(
            $requester,
            $expenseRequest,
            $this->cfdiXmlForReportedCents(250_000, formaPago: '01'),
            250_000,
        )->assertSessionHasNoErrors();

        $warnings = fn (User $user) => $this->actingAs($user)
            ->get(route('expense-requests.show', $expenseRequest))
            ->viewData('page')['props']['expenseRequest']['expense_reports'][0]['fiscal_warnings'];

        $this->assertCount(1, $warnings($accounting));
        $this->assertSame([], $warnings($requester));
    }

    public function test_69b_import_reads_the_sat_csv_and_keeps_only_known_situations(): void
    {
        config()->set('expense_reports.sat.list_69b_min_rows', 2);
        $csv = mb_convert_encoding(
            "Información actualizada al 15 de diciembre de 2026\r\n"
            ."Listado completo de contribuyentes (Artículo 69-B)\r\n"
            ."No,RFC,Nombre del Contribuyente,Situación del contribuyente,Número y fecha de oficio\r\n"
            ."1,AAA010101AAA,\"EMPRESA FANTASMA, S.A. DE C.V.\",Definitivo,500-39-00\r\n"
            ."2,BBB010101BBB,OTRA EMPRESA,Presunto,500-39-01\r\n"
            ."3,CCC010101CCC,EMPRESA LIMPIA,Desvirtuado,500-39-02\r\n"
            ."4,DDD010101DDD,ALGO RARO,Otra cosa,500-39-03\r\n"
            ."5,ÑAÑ140114GY4,EMPRESA CON EÑE,Definitivo,500-39-04\r\n",
            'Windows-1252',
            'UTF-8',
        );
        Http::fake(['*' => Http::response($csv)]);

        $this->artisan('sat:sync-69b')->assertSuccessful();

        $this->assertSame(4, Sat69bTaxpayer::query()->count());
        $this->assertSame(Sat69bSituacion::Definitivo, Sat69bTaxpayer::situationFor('ñañ140114gy4'));
        $this->assertSame(Sat69bSituacion::Definitivo, Sat69bTaxpayer::situationFor('aaa010101aaa'));
        $this->assertSame('EMPRESA FANTASMA, S.A. DE C.V.', Sat69bTaxpayer::query()->where('rfc', 'AAA010101AAA')->value('name'));
        $this->assertSame(Sat69bSituacion::Presunto, Sat69bTaxpayer::situationFor('BBB010101BBB'));
    }

    public function test_69b_import_keeps_the_old_list_when_the_download_looks_broken(): void
    {
        config()->set('expense_reports.sat.list_69b_min_rows', 10);
        Sat69bTaxpayer::query()->create(['rfc' => 'AAA010101AAA', 'situation' => Sat69bSituacion::Definitivo]);

        $this->expectException(RuntimeException::class);

        try {
            app(Sat69bListImporter::class)->import("No,RFC,Nombre,Situación\n1,BBB010101BBB,X,Presunto\n");
        } finally {
            $this->assertSame(1, Sat69bTaxpayer::query()->count());
        }
    }

    public function test_report_without_cfdi_has_no_fiscal_warnings(): void
    {
        $report = ExpenseReport::factory()->create(['cfdi_uuid' => null]);

        $this->assertSame([], ExpenseReportFiscalWarnings::for($report));
    }
}
