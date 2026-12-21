<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ExpenseConcept;
use App\Models\ExpenseRequest;
use App\Models\Syndicate;
use App\Models\SyndicateReceipt;
use App\Models\User;
use Database\Seeders\ApprovalPolicySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SyndicateReceiptTest extends TestCase
{
    use RefreshDatabase;

    private Syndicate $fesil;

    private Syndicate $fenasip;

    protected function setUp(): void
    {
        parent::setUp();
        config(['brand.key' => 'conasim']);
        $this->seed(RoleSeeder::class);
        $this->fesil = Syndicate::query()->create(['name' => 'Federación de Sindicatos Libres', 'short_name' => 'FESIL', 'city' => 'Ciudad Ejemplo']);
        $this->fenasip = Syndicate::query()->create(['name' => 'Federación Nacional de Sindicatos Progresistas', 'short_name' => 'FENASIP']);
    }

    private function asesorOf(Syndicate ...$syndicates): User
    {
        $user = User::factory()->forRole('asesor')->create();
        $user->syndicates()->sync(collect($syndicates)->pluck('id'));

        return $user;
    }

    private function company(Syndicate $syndicate, string $name = 'Empresa Ejemplo SA de CV'): Company
    {
        return Company::query()->create(['syndicate_id' => $syndicate->id, 'name' => $name, 'created_by_user_id' => User::factory()->create()->id]);
    }

    public function test_idhyal_has_no_syndicate_routes_or_permissions(): void
    {
        config(['brand.key' => 'idhyal']);
        $user = User::factory()->forRole('super_admin')->create();

        $this->actingAs($user)->get(route('syndicate-receipts.index'))->assertNotFound();
        $this->actingAs($user)->get(route('companies.index'))->assertNotFound();
        $this->actingAs($user)->get(route('admin.syndicates.index'))->assertNotFound();
        $this->assertArrayNotHasKey('syndicates', PermissionSeeder::catalog());
    }

    public function test_asesor_only_sees_and_uses_assigned_syndicates(): void
    {
        $asesor = $this->asesorOf($this->fesil);
        $this->company($this->fenasip, 'Otra');

        $this->actingAs($asesor)->get(route('syndicate-receipts.create'))
            ->assertInertia(fn (Assert $page) => $page->has('syndicates', 1)->where('syndicates.0.name', 'FESIL'));

        $this->actingAs($asesor)->post(route('companies.store'), ['syndicate_id' => $this->fenasip->id, 'name' => 'Ajena'])
            ->assertSessionHasErrors('syndicate_id');
        $this->actingAs($asesor)->post(route('companies.store'), ['syndicate_id' => $this->fesil->id, 'name' => 'Propia'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('companies', ['name' => 'Propia', 'syndicate_id' => $this->fesil->id]);
    }

    public function test_folios_are_consecutive_per_syndicate_and_scoped(): void
    {
        $asesor = $this->asesorOf($this->fesil, $this->fenasip);
        $empresa = $this->company($this->fesil);
        $other = $this->company($this->fenasip, 'Otra');
        $receipt = fn (Company $c) => ['company_id' => $c->id, 'amount_cents' => 1_234_567, 'issued_on' => now()->toDateString(), 'concept' => 'Aportación del mes'];

        $this->actingAs($asesor)->post(route('syndicate-receipts.store'), $receipt($empresa))->assertRedirect();
        $this->actingAs($asesor)->post(route('syndicate-receipts.store'), $receipt($empresa))->assertRedirect();
        $this->actingAs($asesor)->post(route('syndicate-receipts.store'), $receipt($other))->assertRedirect();

        $this->assertSame([1, 2], SyndicateReceipt::query()->where('syndicate_id', $this->fesil->id)->orderBy('folio')->pluck('folio')->all());
        $this->assertSame([1], SyndicateReceipt::query()->where('syndicate_id', $this->fenasip->id)->pluck('folio')->all());

        // Quien solo tiene FESIL no puede emitir ni ver recibos de FENASIP.
        $fesilOnly = $this->asesorOf($this->fesil);
        $this->actingAs($fesilOnly)->post(route('syndicate-receipts.store'), $receipt($other))->assertSessionHasErrors('company_id');
        $fenasipReceipt = SyndicateReceipt::query()->where('syndicate_id', $this->fenasip->id)->firstOrFail();
        $this->actingAs($fesilOnly)->get(route('syndicate-receipts.pdf', $fenasipReceipt))->assertForbidden();
        $this->actingAs($fesilOnly)->get(route('syndicate-receipts.index'))
            ->assertInertia(fn (Assert $page) => $page->has('receipts.data', 2));
    }

    public function test_pdf_has_folio_and_amount_in_words(): void
    {
        $asesor = $this->asesorOf($this->fesil);
        $receipt = SyndicateReceipt::query()->create([
            'syndicate_id' => $this->fesil->id, 'folio' => 66, 'company_id' => $this->company($this->fesil)->id,
            'amount_cents' => 1_234_567, 'concept' => 'Servicios', 'issued_on' => now(), 'issued_by_user_id' => $asesor->id,
        ]);

        $response = $this->actingAs($asesor)->get(route('syndicate-receipts.pdf', $receipt));

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $html = view('pdf.syndicate-receipt', ['receipt' => $receipt, 'amountInWords' => 'DOCE MIL TRESCIENTOS CUARENTA Y CINCO PESOS 67/100 M.N.', 'generatedAt' => now(), 'brand' => \App\Support\Brand::current()])->render();
        $this->assertStringContainsString('Folio 66', $html);
        $this->assertStringContainsString('Empresa Ejemplo SA de CV', $html);
        $this->assertStringContainsString('Ciudad Ejemplo, a', $html);
    }

    public function test_cancel_needs_permission_and_keeps_the_receipt(): void
    {
        $asesor = $this->asesorOf($this->fesil);
        $receipt = SyndicateReceipt::query()->create([
            'syndicate_id' => $this->fesil->id, 'folio' => 1, 'company_id' => $this->company($this->fesil)->id,
            'amount_cents' => 1_000, 'concept' => 'x', 'issued_on' => now(), 'issued_by_user_id' => $asesor->id,
        ]);

        $this->actingAs($asesor)->post(route('syndicate-receipts.cancel', $receipt), ['reason' => 'error'])->assertForbidden();

        $contabilidad = User::factory()->forRole('contabilidad')->create();
        $contabilidad->syndicates()->sync([$this->fesil->id]);
        $this->actingAs($contabilidad)->post(route('syndicate-receipts.cancel', $receipt), ['reason' => 'Monto equivocado'])->assertRedirect();

        $receipt->refresh();
        $this->assertNotNull($receipt->cancelled_at);
        $this->assertSame('Monto equivocado', $receipt->cancellation_reason);
        $this->assertSame($contabilidad->id, $receipt->cancelled_by_user_id);
    }

    public function test_admin_assigns_syndicates_to_a_user(): void
    {
        $admin = User::factory()->forRole('super_admin')->create();
        $asesor = User::factory()->forRole('asesor')->create();

        $this->actingAs($admin)->get(route('admin.users.edit', $asesor))
            ->assertInertia(fn (Assert $page) => $page->has('syndicates', 2)->where('syndicateIds', []));

        $this->actingAs($admin)->patch(route('admin.users.update', $asesor), [
            'name' => $asesor->name, 'email' => $asesor->email, 'syndicate_ids' => [$this->fenasip->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame([$this->fenasip->id], $asesor->syndicates()->pluck('syndicates.id')->all());
    }

    public function test_expense_request_only_accepts_assigned_syndicate(): void
    {
        Notification::fake();
        $this->seed(ApprovalPolicySeeder::class);
        $asesor = $this->asesorOf($this->fesil);
        $concept = ExpenseConcept::factory()->create(['is_active' => true]);
        $base = ['requested_amount_cents' => 50_000, 'expense_concept_id' => $concept->id, 'delivery_method' => 'cash'];

        $this->actingAs($asesor)->get(route('expense-requests.create'))
            ->assertInertia(fn (Assert $page) => $page->has('syndicates', 1));
        $this->actingAs($asesor)->post(route('expense-requests.store'), [...$base, 'syndicate_id' => $this->fenasip->id])
            ->assertSessionHasErrors('syndicate_id');
        $this->actingAs($asesor)->post(route('expense-requests.store'), [...$base, 'syndicate_id' => $this->fesil->id])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->fesil->id, ExpenseRequest::query()->latest('id')->value('syndicate_id'));
    }

    public function test_idhyal_expense_request_rejects_syndicate(): void
    {
        config(['brand.key' => 'idhyal']);
        $asesor = User::factory()->forRole('asesor')->create();

        $this->actingAs($asesor)->get(route('expense-requests.create'))
            ->assertInertia(fn (Assert $page) => $page->where('syndicates', null));
    }

    public function test_inactive_syndicate_keeps_its_receipts_but_issues_no_more(): void
    {
        $asesor = $this->asesorOf($this->fesil);
        $company = $this->company($this->fesil);
        $receipt = SyndicateReceipt::query()->create([
            'syndicate_id' => $this->fesil->id, 'folio' => 1, 'company_id' => $company->id,
            'amount_cents' => 1_000, 'concept' => 'x', 'issued_on' => now(), 'issued_by_user_id' => $asesor->id,
        ]);
        $this->fesil->update(['is_active' => false]);

        $this->actingAs($asesor)->get(route('syndicate-receipts.index'))
            ->assertInertia(fn (Assert $page) => $page->has('receipts.data', 1)->where('canIssue', false));
        $this->actingAs($asesor)->get(route('syndicate-receipts.pdf', $receipt))->assertOk();
        $this->actingAs($asesor)->post(route('syndicate-receipts.store'), [
            'company_id' => $company->id, 'amount_cents' => 1_000, 'issued_on' => now()->toDateString(), 'concept' => 'x',
        ])->assertSessionHasErrors('company_id');
    }

    public function test_admin_uploads_a_syndicate_logo(): void
    {
        Storage::fake();
        $admin = User::factory()->forRole('super_admin')->create();

        $this->actingAs($admin)->post(route('admin.syndicates.update', $this->fesil), [
            '_method' => 'put', 'name' => $this->fesil->name, 'short_name' => 'FESIL', 'is_active' => '1',
            'logo' => UploadedFile::fake()->image('fesil.png'),
        ])->assertSessionHasNoErrors();

        $path = $this->fesil->refresh()->logo_path;
        Storage::assertExists($path);
        $this->actingAs($admin)->get(route('syndicates.logo', $this->fesil))->assertOk();

        // Cambiar el logo no borra el anterior: queda en el historial y en el disco.
        $this->actingAs($admin)->post(route('admin.syndicates.update', $this->fesil), [
            '_method' => 'put', 'name' => $this->fesil->name, 'short_name' => 'FESIL', 'is_active' => '1',
            'logo' => UploadedFile::fake()->image('fesil-2.png'),
        ])->assertSessionHasNoErrors();
        $this->fesil->refresh();
        $this->assertNotSame($path, $this->fesil->logo_path);
        $this->assertSame($path, $this->fesil->previous_logos[0]['path']);
        $this->assertSame($admin->id, $this->fesil->previous_logos[0]['replaced_by_user_id']);
        Storage::assertExists($path);

        $asesor = $this->asesorOf($this->fesil);
        $this->actingAs($asesor)->get(route('admin.syndicates.index'))->assertForbidden();
    }

    public function test_super_admin_secretary_and_accounting_see_every_syndicate(): void
    {
        foreach (['super_admin', 'secretario_general', 'contabilidad'] as $role) {
            $user = User::factory()->forRole($role)->create();
            $this->assertSame(2, Syndicate::query()->visibleTo($user)->count(), $role);
        }

        $this->assertSame(1, Syndicate::query()->visibleTo($this->asesorOf($this->fesil))->count());
    }

    public function test_syndicates_are_never_deleted(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.syndicates.destroy'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('companies.destroy'));
    }
}
