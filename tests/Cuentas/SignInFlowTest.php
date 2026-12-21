<?php

namespace Tests\Cuentas;

use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\ClientRepository;
use Tests\TestCase;

class SignInFlowTest extends TestCase
{
    use RefreshDatabase;

    private const REDIRECT = 'https://gastos.idhyal.test/auth/cuentas/callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('passport:keys', ['--force' => true]);
    }

    public function test_a_system_gets_the_person_after_the_full_code_and_pkce_exchange(): void
    {
        [$client, $secret] = $this->makeClient();
        $account = Account::create(['name' => 'Ana', 'email' => 'ana@idhyal.test']);
        $account->systems()->attach($client);

        $me = $this->signInAndAskWhoAmI($account, $client, $secret);

        $me->assertOk()->assertExactJson([
            'cuentas_id' => $account->uuid,
            'nombre' => 'Ana',
            'correo' => 'ana@idhyal.test',
            'activo' => true,
            'version' => 1,
        ]);
    }

    public function test_no_data_for_a_system_the_person_cannot_enter(): void
    {
        [$client, $secret] = $this->makeClient();
        [$other] = $this->makeClient('https://gastos.conasim.test/auth/cuentas/callback');
        $account = Account::create(['name' => 'Ana', 'email' => 'ana@idhyal.test']);
        $account->systems()->attach($other);

        $this->signInAndAskWhoAmI($account, $client, $secret)->assertForbidden();
    }

    public function test_a_deactivated_person_gets_no_code(): void
    {
        [$client] = $this->makeClient();
        $account = Account::create(['name' => 'Ana', 'email' => 'ana@idhyal.test']);
        $account->systems()->attach($client);
        $account->forceFill(['deactivated_at' => now()])->save();

        $this->actingAs($account)->get('/oauth/authorize?client_id='.$client->id)->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_sign_out_returns_only_to_a_registered_system(): void
    {
        [$client] = $this->makeClient();
        $account = Account::create(['name' => 'Ana', 'email' => 'ana@idhyal.test']);

        $this->actingAs($account)->get('/salir?client_id='.$client->id)
            ->assertRedirect('https://gastos.idhyal.test');
        $this->assertGuest('web');

        $this->get('/salir?client_id=https://malo.test')->assertRedirect(route('login'));
        $this->get('/salir?client_id=00000000-0000-0000-0000-000000000000')->assertRedirect(route('login'));
    }

    public function test_signing_in_from_the_form_goes_back_to_the_system_as_a_full_page_visit(): void
    {
        $account = Account::create(['name' => 'Ana', 'email' => 'ana@idhyal.test']);
        $account->forceFill(['password' => 'contrasena-larga-1'])->save();

        $this->withSession(['url.intended' => 'http://localhost/oauth/authorize?client_id=x'])
            ->withHeader('X-Inertia', 'true')
            ->post('/login', ['email' => 'ana@idhyal.test', 'password' => 'contrasena-larga-1'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'http://localhost/oauth/authorize?client_id=x');
    }

    /** @return array{Client, string} */
    private function makeClient(string $redirect = self::REDIRECT): array
    {
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Gastos', [$redirect], true);

        return [Client::find($client->id), $client->plainSecret];
    }

    private function signInAndAskWhoAmI(Account $account, Client $client, string $secret): TestResponse
    {
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $authorize = $this->actingAs($account)->get('/oauth/authorize?'.http_build_query([
            'client_id' => $client->id,
            'redirect_uri' => $client->redirect_uris[0],
            'response_type' => 'code',
            'scope' => '',
            'state' => 'estado-1',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]));
        $authorize->assertRedirect();
        parse_str(parse_url($authorize->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('estado-1', $query['state']);

        $token = $this->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $client->id,
            'client_secret' => $secret,
            'redirect_uri' => $client->redirect_uris[0],
            'code_verifier' => $verifier,
            'code' => $query['code'],
        ])->assertOk()->json('access_token');

        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson('/api/me');
    }
}
