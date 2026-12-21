<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Syndicate;
use App\Models\SyndicateReceipt;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Gastos CONASIM con informes conectado: las empresas de los recibos son las de la persona en informes. */
class SyndicateReceiptFromInformesTest extends TestCase
{
    use RefreshDatabase;

    private Syndicate $fesil;

    private User $asesor;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'brand.key' => 'conasim',
            'services.informes' => ['url' => 'https://informes.test', 'secret' => 'secreto-gastos'],
        ]);
        $this->seed(RoleSeeder::class);
        Http::preventStrayRequests();

        $this->fesil = Syndicate::query()->create(['name' => 'Federación de Sindicatos Libres', 'short_name' => 'FESIL']);
        DB::table('informes_syndicates')->insert(['informes_id' => 7, 'name' => 'Alimentos FESIL', 'syndicate_id' => $this->fesil->id]);
        // Sin sindicatos asignados aquí: lo que puede usar lo dice informes.
        $this->asesor = User::factory()->forRole('asesor')->create(['cuentas_id' => (string) Str::uuid()]);
    }

    private function fakeInformes(array $companies): void
    {
        Http::fake(['informes.test/gastos/empresas' => Http::response($companies)]);
    }

    public function test_create_lists_the_companies_from_informes_under_the_paired_syndicate(): void
    {
        $this->fakeInformes([
            ['id' => 41, 'name' => 'Aceros del Norte', 'branch' => 'Planta 2', 'syndicate_id' => 7],
            ['id' => 42, 'name' => 'Sin pareja', 'branch' => null, 'syndicate_id' => 99],
        ]);

        $this->actingAs($this->asesor)->get(route('syndicate-receipts.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('fromInformes', true)
                ->where('informesError', null)
                ->has('syndicates', 1)
                ->where('syndicates.0.id', $this->fesil->id)
                ->where('syndicates.0.companies', [['id' => 41, 'name' => 'Aceros del Norte — Planta 2']]));

        Http::assertSent(fn (HttpRequest $r) => $r->header('X-Cuentas-Actor') === [$this->asesor->cuentas_id] && $r->hasHeader('X-Cuentas-Firma'));
    }

    public function test_issuing_copies_the_company_and_the_receipt_keeps_its_name(): void
    {
        // Al día siguiente la renombran en informes.
        $renamed = [['id' => 41, 'name' => 'Aceros del Norte SA', 'branch' => null, 'syndicate_id' => 7]];
        Http::fake(['informes.test/gastos/empresas' => Http::sequence()
            ->push([['id' => 41, 'name' => 'Aceros del Norte', 'branch' => null, 'syndicate_id' => 7]])
            ->push($renamed)->push($renamed)]);

        $this->actingAs($this->asesor)->post(route('syndicate-receipts.store'), [
            'company_id' => 41, 'amount_cents' => 150_000, 'issued_on' => now()->toDateString(), 'concept' => 'Cuota',
        ])->assertSessionHasNoErrors();

        $receipt = SyndicateReceipt::query()->sole();
        $this->assertSame($this->fesil->id, $receipt->syndicate_id);
        $this->assertSame(1, $receipt->folio);
        $this->assertSame('Aceros del Norte', $receipt->company->name);
        $this->assertSame(41, $receipt->company->informes_id);

        // El recibo viejo conserva su copia; el nuevo lleva el nombre de hoy.
        $this->actingAs($this->asesor)->post(route('syndicate-receipts.store'), [
            'company_id' => 41, 'amount_cents' => 1, 'issued_on' => now()->toDateString(), 'concept' => 'Otra',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, Company::query()->count());
        $this->assertSame('Aceros del Norte', $receipt->fresh()->company->name);
        $this->assertSame('Aceros del Norte SA', SyndicateReceipt::query()->latest('id')->first()->company->name);
        $this->assertSame(2, SyndicateReceipt::query()->latest('id')->first()->folio);

        // Quien lo emitió lo ve y lo descarga aunque no tenga el sindicato asignado aquí.
        // Repetir con el mismo nombre reutiliza la copia.
        $this->actingAs($this->asesor)->post(route('syndicate-receipts.store'), [
            'company_id' => 41, 'amount_cents' => 1, 'issued_on' => now()->toDateString(), 'concept' => 'Tercera',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, Company::query()->count());

        $this->actingAs($this->asesor)->get(route('syndicate-receipts.index'))
            ->assertInertia(fn (Assert $page) => $page->where('receipts.total', 3));
    }

    public function test_a_company_not_among_yours_in_informes_is_rejected(): void
    {
        $this->fakeInformes([['id' => 41, 'name' => 'Aceros del Norte', 'branch' => null, 'syndicate_id' => 7]]);

        $this->actingAs($this->asesor)->post(route('syndicate-receipts.store'), [
            'company_id' => 55, 'amount_cents' => 1, 'issued_on' => now()->toDateString(), 'concept' => 'x',
        ])->assertSessionHasErrors('company_id');
        $this->assertSame(0, SyndicateReceipt::query()->count());
    }

    public function test_informes_down_or_unknown_person_says_why(): void
    {
        Http::fake(['informes.test/gastos/empresas' => Http::response(['message' => 'x'], 403)]);

        $this->actingAs($this->asesor)->get(route('syndicate-receipts.create'))
            ->assertInertia(fn (Assert $page) => $page->has('syndicates', 0)->where('informesError', 'No tienes usuario activo en Informes. Pide que te den acceso.'));
    }

    public function test_companies_are_not_registered_here_anymore(): void
    {
        $admin = User::factory()->forRole('super_admin')->create();
        $this->actingAs($admin)->post(route('companies.store'), ['syndicate_id' => $this->fesil->id, 'name' => 'Libre'])->assertNotFound();
    }

    public function test_several_informes_branches_issue_with_one_syndicate_here(): void
    {
        DB::table('informes_syndicates')->insert(['informes_id' => 8, 'name' => 'Automotriz FESIL', 'syndicate_id' => $this->fesil->id]);
        $this->fakeInformes([
            ['id' => 41, 'name' => 'Bimbo', 'branch' => null, 'syndicate_id' => 7],
            ['id' => 42, 'name' => 'Nissan', 'branch' => 'Aguascalientes', 'syndicate_id' => 8],
        ]);

        $this->actingAs($this->asesor)->get(route('syndicate-receipts.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('syndicates', 1)
                ->where('syndicates.0.id', $this->fesil->id)
                ->has('syndicates.0.companies', 2));
    }

    public function test_pairing_maps_informes_branches_by_initials_name_or_hand(): void
    {
        $fenasip = Syndicate::query()->create(['name' => 'Federación Nacional de Sindicatos Progresistas', 'short_name' => 'FENASIP']);
        $conasim = Syndicate::query()->create(['name' => 'Confederación de Agrupaciones Sindicales Mexicanas', 'short_name' => 'CONASIM']);
        Http::fake(['informes.test/gastos/sindicatos' => Http::response([
            ['id' => 7, 'name' => 'Alimentos FESIL', 'is_active' => true],
            ['id' => 8, 'name' => 'Automotriz FESIL', 'is_active' => true],
            ['id' => 9, 'name' => 'Comercio FENASIP', 'is_active' => true],
            ['id' => 10, 'name' => 'C.T.M.', 'is_active' => true],
            ['id' => 11, 'name' => 'UTCYF', 'is_active' => true],
        ])]);

        $this->artisan('gastos:emparejar-sindicatos', ['--par' => ["{$conasim->id}:10"]])->assertSuccessful();

        $this->assertSame(
            [7 => $this->fesil->id, 8 => $this->fesil->id, 9 => $fenasip->id, 10 => $conasim->id],
            DB::table('informes_syndicates')->orderBy('informes_id')->pluck('syndicate_id', 'informes_id')->all(),
        );
    }

    public function test_whoever_sees_every_syndicate_here_gets_every_informes_company(): void
    {
        $admin = User::factory()->forRole('super_admin')->create();
        Http::fake(['informes.test/gastos/empresas/todas' => Http::response([
            ['id' => 41, 'name' => 'Bimbo', 'branch' => null, 'syndicate_id' => 7],
        ])]);

        $this->actingAs($admin)->get(route('syndicate-receipts.create'))
            ->assertInertia(fn (Assert $page) => $page->where('informesError', null)->has('syndicates.0.companies', 1));

        Http::assertSent(fn (HttpRequest $r) => $r->header('X-Cuentas-Actor') === [''] || ! $r->hasHeader('X-Cuentas-Actor'));
    }

    public function test_admin_assigns_informes_branches_to_syndicates_here(): void
    {
        $admin = User::factory()->forRole('super_admin')->create();
        Http::fake(['informes.test/gastos/sindicatos' => Http::response([
            ['id' => 7, 'name' => 'Alimentos FESIL', 'is_active' => true],
            ['id' => 13, 'name' => 'C.T.M.', 'is_active' => true],
        ])]);

        $this->actingAs($admin)->get(route('admin.syndicates.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('branches.0.name', 'Alimentos FESIL')->where('branches.0.syndicate_id', $this->fesil->id)
                ->where('branches.1.name', 'C.T.M.')->where('branches.1.syndicate_id', null));

        $this->actingAs($admin)->put(route('admin.informes-branches.update', 13), ['name' => 'C.T.M.', 'syndicate_id' => $this->fesil->id])->assertRedirect();
        $this->assertSame($this->fesil->id, DB::table('informes_syndicates')->where('informes_id', 13)->value('syndicate_id'));

        $this->actingAs($admin)->put(route('admin.informes-branches.update', 7), ['name' => 'Alimentos FESIL', 'syndicate_id' => null])->assertRedirect();
        $this->assertFalse(DB::table('informes_syndicates')->where('informes_id', 7)->exists());

        $this->actingAs($this->asesor)->put(route('admin.informes-branches.update', 13), ['name' => 'C.T.M.', 'syndicate_id' => null])->assertForbidden();
    }
}
