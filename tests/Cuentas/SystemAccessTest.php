<?php

namespace Tests\Cuentas;

use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\ClientRepository;
use Tests\TestCase;

/** La ficha de la persona en cuentas lee y guarda su rol, región y sindicatos en cada gastos. */
class SystemAccessTest extends TestCase
{
    use RefreshDatabase;

    private Account $admin;

    private Account $ana;

    private Client $conasim;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('CONASIM', ['https://gastos.conasim.test/auth/cuentas/callback'], true);
        $this->conasim = Client::find($client->id);
        $this->conasim->forceFill(['webhook_secret' => 'secreto'])->save();

        $this->admin = Account::create(['name' => 'Admin', 'email' => 'admin@conasim.test', 'is_admin' => true]);
        $this->admin->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->ana = Account::create(['name' => 'Ana', 'email' => 'ana@conasim.test']);
        $this->ana->systems()->attach($this->conasim->id);
    }

    public function test_edit_page_shows_each_systems_access_or_why_not(): void
    {
        Http::fake(['gastos.conasim.test/cuentas/acceso/*' => Http::sequence()
            ->push(['persona' => ['role_id' => 3], 'syndicates' => []])
            ->push(['message' => 'x'], 403)]);

        $this->withoutVite()->actingAs($this->admin)->get("/usuarios/{$this->ana->id}")
            ->assertInertia(fn ($page) => $page->where('accesos.0.datos.persona.role_id', 3)->where('accesos.0.error', null));

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'GET'
            && $r->url() === "https://gastos.conasim.test/cuentas/acceso/{$this->ana->uuid}"
            && $r->header('X-Cuentas-Actor') === [$this->admin->uuid]
            && $r->hasHeader('X-Cuentas-Firma'));

        $this->withoutVite()->actingAs($this->admin)->get("/usuarios/{$this->ana->id}")
            ->assertInertia(fn ($page) => $page->where('accesos.0.error', 'En CONASIM tu usuario no tiene permiso de administrar usuarios.'));
    }

    public function test_a_system_with_its_own_access_only_gets_a_link(): void
    {
        $this->conasim->forceFill(['manages_access' => false])->save(); // como Informes

        $this->withoutVite()->actingAs($this->admin)->get("/usuarios/{$this->ana->id}")
            ->assertInertia(fn ($page) => $page->where('accesos.0.enlace', 'https://gastos.conasim.test/auth/cuentas/redirect')->where('accesos.0.datos', null));
        $this->actingAs($this->admin)->put("/usuarios/{$this->ana->id}/acceso/{$this->conasim->id}", ['role_id' => 1])->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_saving_forwards_to_the_system_and_brings_back_its_errors(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['errors' => ['role_id' => ['No tiene permiso para asignar este rol.']]], 422)
            ->push(['persona' => []])]);

        $this->actingAs($this->admin)->put("/usuarios/{$this->ana->id}/acceso/{$this->conasim->id}", ['role_id' => 1])
            ->assertSessionHasErrors(['role_id' => 'No tiene permiso para asignar este rol.']);

        $this->actingAs($this->admin)->put("/usuarios/{$this->ana->id}/acceso/{$this->conasim->id}", ['role_id' => 2, 'region_id' => 5])
            ->assertSessionHas('status');

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && $r->data() === ['role_id' => 2, 'region_id' => 5]);
        $this->assertDatabaseHas('account_events', ['account_id' => $this->ana->id, 'action' => 'acceso']);
    }

    public function test_only_for_systems_the_person_enters(): void
    {
        $this->ana->systems()->detach();

        $this->actingAs($this->admin)->put("/usuarios/{$this->ana->id}/acceso/{$this->conasim->id}", ['role_id' => 2])->assertNotFound();
        Http::assertNothingSent();
    }
}
