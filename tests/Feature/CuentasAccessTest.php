<?php

namespace Tests\Feature;

use App\Models\Region;
use App\Models\Role;
use App\Models\State;
use App\Models\Syndicate;
use App\Models\User;
use App\Support\CuentasSignature;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Cuentas cambia rol, región y área de una persona en un gastos, con los permisos que su admin tiene aquí. */
class CuentasAccessTest extends TestCase
{
    use RefreshDatabase;

    private const ENV = [
        'CUENTAS_URL' => 'https://cuentas.test',
        'CUENTAS_WEBHOOK_SECRET' => 'secreto-aviso',
    ];

    private User $admin;

    private User $person;

    protected function setUp(): void
    {
        foreach (self::ENV as $k => $v) {
            putenv("{$k}={$v}");
            $_ENV[$k] = $_SERVER[$k] = $v;
        }
        parent::setUp();
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);

        $this->admin = $this->userWithRole('super_admin');
        $this->person = $this->userWithRole(null);
    }

    protected function tearDown(): void
    {
        foreach (array_keys(self::ENV) as $k) {
            putenv($k);
            unset($_ENV[$k], $_SERVER[$k]);
        }
        parent::tearDown();
    }

    public function test_reads_current_access_and_catalogs(): void
    {
        $this->signed('GET', $this->person)
            ->assertOk()
            ->assertJsonPath('persona.role_id', null)
            ->assertJsonPath('syndicates', null)
            ->assertJsonFragment(['name' => 'Asesor']);
    }

    public function test_sets_role_region_and_state_and_only_those(): void
    {
        $region = Region::create(['name' => 'Norte', 'code' => 'N']);
        $state = State::create(['name' => 'Sonora', 'code' => 'SON', 'region_id' => $region->id]);
        $this->person->forceFill(['phone' => '5551234567'])->save();

        $this->signed('PUT', $this->person, ['role_id' => $this->role('asesor'), 'region_id' => $region->id, 'state_id' => $state->id])
            ->assertOk()
            ->assertJsonPath('persona.role_id', $this->role('asesor'));

        $this->person->refresh();
        $this->assertSame([$this->role('asesor'), $region->id, $state->id], [$this->person->role_id, $this->person->region_id, $this->person->state_id]);
        $this->assertSame('5551234567', $this->person->phone);
    }

    public function test_syndicates_only_where_the_brand_has_them(): void
    {
        config(['brand.key' => 'conasim']);
        $syndicate = Syndicate::create(['name' => 'Sindicato Demo', 'is_active' => true]);

        $this->signed('PUT', $this->person, ['role_id' => $this->role('asesor'), 'syndicate_ids' => [$syndicate->id]])
            ->assertOk()
            ->assertJsonPath('persona.syndicate_ids', [$syndicate->id])
            ->assertJsonPath('syndicates.0.name', 'Sindicato Demo');
    }

    public function test_uses_the_actors_own_permissions_here(): void
    {
        $secretary = $this->userWithRole('secretario_general');
        $plain = $this->userWithRole('asesor');

        // Sin permiso de administrar usuarios aquí, no ve ni cambia nada.
        $this->signed('GET', $this->person, actor: $plain)->assertForbidden();
        // Puede administrar, pero no dar acceso total.
        $this->signed('PUT', $this->person, ['role_id' => $this->role('super_admin')], $secretary)->assertUnprocessable();
        // Nadie cambia su propio rol.
        $this->signed('PUT', $this->admin, ['role_id' => $this->role('asesor')])->assertUnprocessable();
        // Sin usuario aquí, nada.
        $this->signed('GET', $this->person, actor: (new User)->forceFill(['cuentas_id' => (string) Str::uuid()]))->assertForbidden();
    }

    public function test_rejects_bad_or_reused_signatures(): void
    {
        $url = '/cuentas/acceso/'.$this->person->cuentas_id;
        $body = json_encode(['role_id' => $this->role('asesor')]);

        $wrong = CuentasSignature::headers('otro-secreto', 'PUT', $url, $this->admin->cuentas_id, $body);
        $this->call('PUT', $url, [], [], [], $this->server($wrong), $body)->assertUnauthorized();

        // Una firma de lectura no sirve para escribir.
        $read = CuentasSignature::headers('secreto-aviso', 'GET', $url, $this->admin->cuentas_id);
        $this->call('PUT', $url, [], [], [], $this->server($read), $body)->assertUnauthorized();

        $this->assertNull($this->person->fresh()->role_id);
    }

    public function test_bulk_sets_only_what_was_sent_and_keeps_the_rest(): void
    {
        $north = Region::create(['name' => 'Norte', 'code' => 'N']);
        $south = Region::create(['name' => 'Sur', 'code' => 'S']);
        $state = State::create(['name' => 'Sonora', 'code' => 'SON', 'region_id' => $north->id]);
        $other = $this->userWithRole('asesor');
        $other->forceFill(['region_id' => $north->id, 'state_id' => $state->id])->save();
        $ids = [$this->person->cuentas_id, $other->cuentas_id];

        $this->signedMany('PUT', ['personas' => $ids, 'role_id' => $this->role('contabilidad')])
            ->assertOk()->assertJsonPath('cambiadas', $ids);
        $this->assertSame([$this->role('contabilidad'), $north->id, $state->id], [$other->refresh()->role_id, $other->region_id, $other->state_id]);
        $this->assertSame($this->role('contabilidad'), $this->person->refresh()->role_id);

        // Cambiar de región suelta el estado, que era de la otra.
        $this->signedMany('PUT', ['personas' => $ids, 'region_id' => $south->id])->assertOk();
        $this->assertSame([$south->id, null], [$other->refresh()->region_id, $other->state_id]);

        $this->signedMany('PUT', ['personas' => $ids, 'region_id' => $south->id, 'state_id' => $state->id])->assertJsonValidationErrors('state_id');
        $this->signedMany('PUT', ['personas' => $ids])->assertJsonValidationErrors('role_id');
        $this->signedMany('PUT', ['personas' => $ids, 'role_id' => null])->assertJsonValidationErrors('role_id');

        $this->signedMany('GET')->assertOk()
            ->assertJsonFragment(['cuentas_id' => $other->cuentas_id, 'role_id' => $this->role('contabilidad'), 'region_id' => $south->id, 'state_id' => null, 'department_id' => null, 'syndicate_ids' => null]);
    }

    public function test_bulk_adds_or_replaces_syndicates(): void
    {
        config(['brand.key' => 'conasim']);
        [$a, $b] = [Syndicate::create(['name' => 'A', 'is_active' => true]), Syndicate::create(['name' => 'B', 'is_active' => true])];
        $this->person->syndicates()->attach($a);
        $ids = [$this->person->cuentas_id];

        $this->signedMany('PUT', ['personas' => $ids, 'syndicate_ids' => [$b->id]])->assertOk();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $this->person->syndicates()->pluck('syndicates.id')->all());

        $this->signedMany('PUT', ['personas' => $ids, 'syndicate_ids' => [$b->id], 'reemplazar_sindicatos' => true])->assertOk();
        $this->assertSame([$b->id], $this->person->syndicates()->pluck('syndicates.id')->all());
    }

    public function test_bulk_applies_the_actors_permissions_person_by_person(): void
    {
        $secretary = $this->userWithRole('secretario_general');
        $missing = (string) Str::uuid();

        $response = $this->signedMany('PUT', ['personas' => [$this->person->cuentas_id, $this->admin->cuentas_id, $secretary->cuentas_id, $missing], 'role_id' => $this->role('asesor')], $secretary)
            ->assertOk()->assertJsonPath('cambiadas', [$this->person->cuentas_id]);
        $this->assertEqualsCanonicalizing([$this->admin->cuentas_id, $secretary->cuentas_id, $missing], array_keys($response->json('errores')));
        $this->assertSame($this->role('super_admin'), $this->admin->refresh()->role_id);

        $this->signedMany('PUT', ['personas' => [$this->person->cuentas_id], 'role_id' => $this->role('super_admin')], $secretary)->assertJsonPath('cambiadas', []);
        $this->signedMany('GET', actor: $this->person)->assertForbidden();
        $this->signedMany('PUT', ['personas' => [$secretary->cuentas_id], 'role_id' => $this->role('asesor')], $this->person)->assertForbidden();
    }

    private function signedMany(string $method, array $data = [], ?User $actor = null): TestResponse
    {
        $body = $method === 'GET' ? '' : json_encode($data);
        $headers = CuentasSignature::headers('secreto-aviso', $method, '/cuentas/accesos', ($actor ?? $this->admin)->cuentas_id, $body);

        return $this->call($method, '/cuentas/accesos', [], [], [], $this->server($headers), $body);
    }

    private function signed(string $method, User $target, array $data = [], ?User $actor = null): TestResponse
    {
        $url = '/cuentas/acceso/'.$target->cuentas_id;
        $body = $method === 'GET' ? '' : json_encode($data);
        $headers = CuentasSignature::headers('secreto-aviso', $method, $url, ($actor ?? $this->admin)->cuentas_id, $body);

        return $this->call($method, $url, [], [], [], $this->server($headers), $body);
    }

    /** @param  array<string, string>  $headers */
    private function server(array $headers): array
    {
        return collect($headers)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])
            ->merge(['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'])->all();
    }

    private function role(string $slug): int
    {
        return Role::where('slug', $slug)->value('id');
    }

    private function userWithRole(?string $slug): User
    {
        return User::factory()->create([
            'cuentas_id' => (string) Str::uuid(),
            'role_id' => $slug === null ? null : $this->role($slug),
        ]);
    }
}
