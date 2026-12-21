<?php

namespace Tests\Cuentas;

use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\ClientRepository;
use Tests\TestCase;

/** Desde cuentas se asigna el acceso de muchas personas con una sola llamada al gastos. */
class BulkAccessTest extends TestCase
{
    use RefreshDatabase;

    private Account $admin;

    private Account $ana;

    private Account $luis;

    private Account $other;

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
        [$this->ana, $this->luis, $this->other] = array_map(fn ($n) => Account::create(['name' => $n, 'email' => strtolower($n).'@conasim.test']), ['Ana', 'Luis', 'Eva']);
        $this->ana->systems()->attach($this->conasim->id);
        $this->luis->systems()->attach($this->conasim->id);
    }

    public function test_lists_who_is_there_with_their_access(): void
    {
        Http::fake(['gastos.conasim.test/cuentas/accesos' => Http::response([
            'personas' => [['cuentas_id' => $this->ana->uuid, 'role_id' => 3], ['cuentas_id' => $this->other->uuid, 'role_id' => 1]],
            'roles' => [['id' => 3, 'name' => 'Asesor']],
        ])]);

        $this->withoutVite()->actingAs($this->admin)->get('/usuarios/accesos')
            ->assertInertia(fn ($page) => $page
                ->has('personas', 1)
                ->where('personas.0.nombre', 'Ana')
                ->where('personas.0.role_id', 3)
                ->where('sin_llegar', 1) // Luis
                ->where('catalogos.roles.0.name', 'Asesor'));
    }

    public function test_says_when_the_system_cannot_do_it_yet(): void
    {
        Http::fake(['*' => Http::response([], 404)]);

        $this->withoutVite()->actingAs($this->admin)->get('/usuarios/accesos')
            ->assertInertia(fn ($page) => $page->where('catalogos', null)->where('error', 'CONASIM aún no tiene la versión que permite asignar en bloque: hay que desplegarlo.'));
    }

    public function test_applies_once_to_everyone_and_reports_who_was_rejected(): void
    {
        Http::fake(['*' => Http::response(['cambiadas' => [$this->ana->uuid], 'errores' => [$this->luis->uuid => 'No tiene permiso.']])]);

        $this->actingAs($this->admin)->put("/usuarios/accesos/{$this->conasim->id}", [
            'ids' => [$this->ana->id, $this->luis->id, $this->other->id], 'role_id' => 3,
        ])
            ->assertSessionHas('status', 'Se guardó el acceso de 1 persona en CONASIM.')
            ->assertSessionHasErrors(['personas' => 'Luis: No tiene permiso.']);

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && $r->hasHeader('X-Cuentas-Firma')
            && $r['role_id'] === 3 && ! array_key_exists('region_id', $r->data())
            && collect($r['personas'])->sort()->values()->all() === collect([$this->ana->uuid, $this->luis->uuid])->sort()->values()->all());
        $this->assertDatabaseHas('account_events', ['account_id' => $this->ana->id, 'action' => 'acceso']);
        $this->assertDatabaseMissing('account_events', ['account_id' => $this->luis->id]);
    }

    public function test_only_admins_and_only_systems_that_let_cuentas_manage_access(): void
    {
        $this->actingAs($this->ana)->get('/usuarios/accesos')->assertForbidden();

        $this->conasim->forceFill(['manages_access' => false])->save(); // como Informes
        $this->actingAs($this->admin)->put("/usuarios/accesos/{$this->conasim->id}", ['ids' => [$this->ana->id], 'role_id' => 3])->assertNotFound();
        Http::assertNothingSent();
    }
}
