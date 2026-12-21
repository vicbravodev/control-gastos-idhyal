<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Gastos con cuentas encendido (CUENTAS_URL puesto). */
class CuentasClientTest extends TestCase
{
    use RefreshDatabase;

    private const ENV = [
        'CUENTAS_URL' => 'https://cuentas.test',
        'CUENTAS_CLIENT_ID' => 'cliente-1',
        'CUENTAS_CLIENT_SECRET' => 'secreto-cliente',
        'CUENTAS_WEBHOOK_SECRET' => 'secreto-aviso',
    ];

    protected function setUp(): void
    {
        // Las rutas de cuentas se registran al arrancar, así que el entorno va antes.
        foreach (self::ENV as $k => $v) {
            putenv("{$k}={$v}");
            $_ENV[$k] = $_SERVER[$k] = $v;
        }
        parent::setUp();
        $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        foreach (array_keys(self::ENV) as $k) {
            putenv($k);
            unset($_ENV[$k], $_SERVER[$k]);
        }
        parent::tearDown();
    }

    public function test_login_goes_to_cuentas_with_state_and_pkce(): void
    {
        $this->get('/login')->assertRedirect(route('cuentas.redirect'));

        $location = $this->get('/auth/cuentas/redirect')->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);

        $this->assertStringStartsWith('https://cuentas.test/oauth/authorize?', $location);
        $this->assertSame('cliente-1', $q['client_id']);
        $this->assertSame(url('auth/cuentas/callback'), $q['redirect_uri']);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame(40, strlen($q['state']));
    }

    public function test_first_sign_in_creates_the_person_without_role_and_waits_for_one(): void
    {
        $uuid = (string) Str::uuid();
        $this->fakeCuentas(['cuentas_id' => $uuid, 'nombre' => 'Ana', 'correo' => 'ana@idhyal.test', 'activo' => true, 'version' => 1]);

        $this->signIn()->assertRedirect(route('dashboard'));

        $ana = User::where('cuentas_id', $uuid)->firstOrFail();
        $this->assertAuthenticatedAs($ana);
        $this->assertNull($ana->role_id);
        $this->assertNull($ana->password);
        $this->get('/dashboard')->assertForbidden()->assertInertia(fn ($p) => $p->component('auth/acceso-pendiente'));

        $ana->forceFill(['role_id' => Role::where('slug', 'asesor')->value('id')])->save();
        $this->actingAs($ana->fresh())->get('/dashboard')->assertOk();
    }

    public function test_a_wrong_state_never_signs_in(): void
    {
        $this->get('/auth/cuentas/redirect');

        $this->get('/auth/cuentas/callback?code=x&state=otro')->assertForbidden();
        $this->assertGuest();
    }

    public function test_no_access_in_cuentas_means_no_entry(): void
    {
        Http::fake([
            'cuentas.test/oauth/token' => Http::response(['access_token' => 't']),
            'cuentas.test/api/me' => Http::response(['message' => 'Sin acceso'], 403),
        ]);

        $this->signIn()->assertForbidden()->assertInertia(fn ($p) => $p->component('auth/cuentas-error'));
        $this->assertGuest();
    }

    public function test_never_links_by_email_to_an_existing_local_user(): void
    {
        User::factory()->create(['email' => 'ana@idhyal.test']);
        $this->fakeCuentas(['cuentas_id' => (string) Str::uuid(), 'nombre' => 'Ana', 'correo' => 'ana@idhyal.test', 'activo' => true, 'version' => 1]);

        $this->signIn()->assertForbidden();
        $this->assertGuest();
    }

    public function test_the_password_form_does_not_let_anyone_in(): void
    {
        $user = User::factory()->forRole('super_admin')->create(['password' => 'contrasena-larga-1']);

        $this->post('/login', ['email' => $user->email, 'password' => 'contrasena-larga-1']);
        $this->assertGuest();
    }

    public function test_webhook_creates_updates_ignores_old_versions_and_deactivates(): void
    {
        $uuid = (string) Str::uuid();
        $send = fn (array $extra) => $this->webhook(['cuentas_id' => $uuid, 'nombre' => 'Ana', 'correo' => 'ana@idhyal.test', 'activo' => true, ...$extra]);

        $send(['version' => 2])->assertNoContent();
        $ana = User::where('cuentas_id', $uuid)->firstOrFail();

        $send(['version' => 1, 'nombre' => 'Viejo'])->assertNoContent();
        $this->assertSame('Ana', $ana->fresh()->name);

        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $ana->id, 'payload' => '', 'last_activity' => time()]);
        $send(['version' => 3, 'activo' => false])->assertNoContent();
        $this->assertNotNull($ana->fresh()->deactivated_at);
        $this->assertDatabaseMissing('sessions', ['user_id' => $ana->id]);

        $send(['version' => 4])->assertNoContent();
        $this->assertNull($ana->fresh()->deactivated_at);
    }

    public function test_webhook_rejects_bad_signatures_old_timestamps_and_taken_emails(): void
    {
        $body = ['cuentas_id' => (string) Str::uuid(), 'nombre' => 'Ana', 'correo' => 'ana@idhyal.test', 'activo' => true, 'version' => 1];

        $this->webhook($body, secret: 'otro')->assertUnauthorized();
        $this->webhook($body, timestamp: time() - 600)->assertUnauthorized();

        User::factory()->create(['email' => 'ana@idhyal.test']);
        $this->webhook($body)->assertStatus(409);
    }

    public function test_session_ends_after_ten_hours_even_if_used(): void
    {
        $user = User::factory()->forRole('super_admin')->create();

        $this->actingAs($user)->withSession(['cuentas.signed_in_at' => now()->subHours(11)->timestamp])
            ->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_password_and_people_are_managed_in_cuentas(): void
    {
        $admin = User::factory()->forRole('super_admin')->create();
        $this->actingAs($admin)->withSession(['cuentas.signed_in_at' => now()->timestamp]);

        $this->get('/dashboard')->assertInertia(fn ($p) => $p->where('cuentas.url', 'https://cuentas.test/'));
        $this->get('/settings/security')->assertRedirect('https://cuentas.test/settings/security');
        $this->get(route('admin.users.create'))->assertRedirect('https://cuentas.test/usuarios/nuevo');
        $this->post('/logout')->assertRedirect('https://cuentas.test/salir?client_id=cliente-1');
    }

    public function test_emergency_link_works_once(): void
    {
        $user = User::factory()->forRole('super_admin')->create();
        $url = URL::temporarySignedRoute('cuentas.emergencia', now()->addMinutes(10), ['user' => $user->id]);

        $this->get($url)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        auth()->logout();
        $this->get($url)->assertForbidden();
    }

    /** @param  array<string, mixed>  $me */
    private function fakeCuentas(array $me): void
    {
        Http::fake([
            'cuentas.test/oauth/token' => Http::response(['access_token' => 't']),
            'cuentas.test/api/me' => Http::response($me),
        ]);
    }

    private function signIn(): TestResponse
    {
        $location = $this->get('/auth/cuentas/redirect')->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);

        return $this->get('/auth/cuentas/callback?'.http_build_query(['code' => 'c', 'state' => $q['state']]));
    }

    /** @param  array<string, mixed>  $body */
    private function webhook(array $body, string $secret = 'secreto-aviso', ?int $timestamp = null): TestResponse
    {
        $json = json_encode($body);
        $ts = (string) ($timestamp ?? time());

        return $this->call('POST', '/cuentas/aviso', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CUENTAS_TIMESTAMP' => $ts,
            'HTTP_X_CUENTAS_FIRMA' => hash_hmac('sha256', $ts.'.'.$json, $secret),
        ], $json);
    }
}
