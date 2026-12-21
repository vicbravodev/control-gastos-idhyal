<?php

namespace Tests\Cuentas;

use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use App\Cuentas\Notifications\Invitation;
use App\Cuentas\Notifications\PasswordLink;
use App\Support\CuentasSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\ClientRepository;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Los sistemas comprueban aquí lo que la persona escribe en su propio dominio. */
class SystemSignInTest extends TestCase
{
    use RefreshDatabase;

    private Client $idhyal;

    private Client $conasim;

    private Account $ana;

    protected function setUp(): void
    {
        parent::setUp();
        $this->idhyal = $this->system('IDHYAL', 'https://gastos.idhyal.test');
        $this->conasim = $this->system('CONASIM', 'https://gastos.conasim.test');
        $this->ana = Account::create(['name' => 'Ana', 'email' => 'ana@idhyal.test']);
        $this->ana->forceFill(['password' => 'contrasena-larga-1'])->save();
        $this->ana->systems()->attach($this->idhyal->id);
    }

    public function test_right_password_returns_the_person(): void
    {
        $this->ask('entrar', ['email' => ' ANA@idhyal.test', 'password' => 'contrasena-larga-1'])
            ->assertOk()->assertExactJson(['persona' => $this->ana->fresh()->toPerson()]);
    }

    public function test_only_a_registered_system_with_its_signature_can_ask(): void
    {
        $data = ['email' => 'ana@idhyal.test', 'password' => 'contrasena-larga-1'];

        $this->postJson('/api/entrar', $data)->assertUnauthorized();
        $this->ask('entrar', $data, secret: 'otro')->assertUnauthorized();
        $this->idhyal->forceFill(['revoked' => true])->save();
        $this->ask('entrar', $data)->assertUnauthorized();
    }

    public function test_wrong_password_unknown_email_no_password_and_deactivated_get_the_same_answer(): void
    {
        Account::create(['name' => 'Sin', 'email' => 'sin@idhyal.test'])->systems()->attach($this->idhyal->id);
        $expected = ['errors' => ['email' => [__('auth.failed')]]];

        $this->ask('entrar', ['email' => 'ana@idhyal.test', 'password' => 'mala'])->assertUnprocessable()->assertJson($expected);
        $this->ask('entrar', ['email' => 'nadie@idhyal.test', 'password' => 'mala'])->assertUnprocessable()->assertJson($expected);
        $this->ask('entrar', ['email' => 'sin@idhyal.test', 'password' => 'mala'])->assertUnprocessable()->assertJson($expected);

        $this->ana->forceFill(['deactivated_at' => now()])->save();
        $this->ask('entrar', ['email' => 'ana@idhyal.test', 'password' => 'contrasena-larga-1'])->assertUnprocessable()->assertJson($expected);
    }

    public function test_no_access_to_that_system_is_forbidden(): void
    {
        $this->ask('entrar', ['email' => 'ana@idhyal.test', 'password' => 'contrasena-larga-1'], $this->conasim)->assertForbidden();
    }

    public function test_attempts_are_counted_across_systems(): void
    {
        foreach ([$this->idhyal, $this->conasim, $this->idhyal, $this->conasim, $this->idhyal] as $system) {
            $this->ask('entrar', ['email' => 'ana@idhyal.test', 'password' => 'mala', 'ip' => '1.1.1.1'], $system);
        }

        $right = ['email' => 'ana@idhyal.test', 'password' => 'contrasena-larga-1'];
        $this->ask('entrar', [...$right, 'ip' => '1.1.1.1'])->assertUnprocessable();
        $this->ask('entrar', [...$right, 'ip' => '2.2.2.2'])->assertOk(); // no bloquea a la persona desde otro lugar
    }

    public function test_two_factor_needs_a_valid_code_from_the_same_system(): void
    {
        $secret = $this->withTwoFactor();
        $this->ana->systems()->attach($this->conasim->id);

        $answer = $this->ask('entrar', ['email' => 'ana@idhyal.test', 'password' => 'contrasena-larga-1'])->assertOk()->assertJsonMissingPath('persona');
        $challenge = $answer->json('reto');
        $code = app(Google2FA::class)->getCurrentOtp($secret);

        $this->ask('entrar/codigo', ['reto' => 'inventado', 'code' => $code])->assertGone();
        $this->ask('entrar/codigo', ['reto' => $challenge, 'code' => $code], $this->conasim)->assertGone();
        $this->ask('entrar/codigo', ['reto' => $challenge])->assertJsonValidationErrors('code');
        $this->ask('entrar/codigo', ['reto' => $challenge, 'code' => $code === '000000' ? '000001' : '000000'])->assertJsonValidationErrors('code');
        $this->ask('entrar/codigo', ['reto' => $challenge, 'code' => $code])->assertOk()->assertJsonPath('persona.cuentas_id', $this->ana->uuid);
        $this->ask('entrar/codigo', ['reto' => $challenge, 'code' => $code])->assertGone(); // un solo uso
    }

    public function test_a_recovery_code_works_once_and_guesses_are_limited(): void
    {
        $this->withTwoFactor();
        $challenge = fn () => $this->ask('entrar', ['email' => 'ana@idhyal.test', 'password' => 'contrasena-larga-1'])->json('reto');

        $this->ask('entrar/codigo', ['reto' => $challenge(), 'recovery_code' => 'rescate-1'])->assertOk();
        foreach (range(1, 4) as $_) {
            $this->ask('entrar/codigo', ['reto' => $challenge(), 'recovery_code' => 'rescate-1'])->assertJsonValidationErrors('recovery_code');
        }
        $this->travel(61)->seconds();
        $this->ask('entrar/codigo', ['reto' => $challenge(), 'recovery_code' => 'rescate-2'])->assertOk();
    }

    public function test_code_guesses_are_limited_per_person_even_with_new_challenges(): void
    {
        $this->withTwoFactor();
        foreach (range(1, 5) as $i) {
            $reto = $this->ask('entrar', ['email' => 'ana@idhyal.test', 'password' => 'contrasena-larga-1', 'ip' => "1.1.1.{$i}"])->json('reto');
            $this->ask('entrar/codigo', ['reto' => $reto, 'recovery_code' => 'malo']);
        }

        $reto = $this->ask('entrar', ['email' => 'ana@idhyal.test', 'password' => 'contrasena-larga-1', 'ip' => '1.1.1.9'])->json('reto');
        $this->ask('entrar/codigo', ['reto' => $reto, 'recovery_code' => 'rescate-1'])->assertJsonValidationErrors('recovery_code');
    }

    public function test_forgotten_password_link_opens_in_the_system_that_asked(): void
    {
        Notification::fake();

        $this->ask('contrasena/enlace', ['email' => 'nadie@idhyal.test'])->assertNoContent();
        $this->ask('contrasena/enlace', ['email' => 'ana@idhyal.test'], $this->conasim)->assertNoContent(); // sin acceso ahí
        Notification::assertNothingSent();

        $this->ask('contrasena/enlace', ['email' => 'ana@idhyal.test'])->assertNoContent();
        $this->ask('contrasena/enlace', ['email' => 'ana@idhyal.test'])->assertNoContent(); // uno por minuto
        Notification::assertSentToTimes($this->ana, PasswordLink::class, 1);

        $mail = (new PasswordLink($this->idhyal))->toMail($this->ana);
        $this->assertStringStartsWith('https://gastos.idhyal.test/reset-password/', $mail->actionUrl);
        $this->assertSame(['notificaciones@idhyal.test', 'IDHYAL'], $mail->from);
        preg_match('#reset-password/([^?]+)#', $mail->actionUrl, $m);

        $new = ['email' => 'ana@idhyal.test', 'token' => $m[1], 'password' => 'otra-larga-22', 'password_confirmation' => 'otra-larga-22'];
        $this->ask('contrasena/nueva', [...$new, 'token' => 'malo'])->assertJsonValidationErrors('email');
        $this->ask('contrasena/nueva', [...$new, 'password_confirmation' => 'no'])->assertJsonValidationErrors('password');
        $this->ask('contrasena/nueva', $new)->assertNoContent();
        $this->assertTrue(Hash::check('otra-larga-22', $this->ana->fresh()->password));
        $this->ask('contrasena/nueva', $new)->assertJsonValidationErrors('email'); // un solo uso
    }

    public function test_the_invitation_opens_in_the_company_domain(): void
    {
        $this->assertStringStartsWith('https://gastos.idhyal.test/reset-password/', (new Invitation)->toMail($this->ana)->actionUrl);

        $admin = Account::create(['name' => 'Solo cuentas', 'email' => 'x@idhyal.test']);
        $this->assertStringStartsWith(url('reset-password'), (new Invitation)->toMail($admin)->actionUrl);
    }

    public function test_changing_the_password_asks_for_the_current_one(): void
    {
        $data = ['cuentas_id' => $this->ana->uuid, 'current_password' => 'contrasena-larga-1', 'password' => 'otra-larga-22', 'password_confirmation' => 'otra-larga-22'];

        $this->ask('contrasena/cambio', $data, $this->conasim)->assertForbidden();
        $this->ask('contrasena/cambio', [...$data, 'current_password' => 'mala'])->assertJsonValidationErrors('current_password');
        $this->ask('contrasena/cambio', $data)->assertNoContent();
        $this->assertTrue(Hash::check('otra-larga-22', $this->ana->fresh()->password));
    }

    private function system(string $name, string $url): Client
    {
        $client = Client::find(app(ClientRepository::class)->createAuthorizationCodeGrantClient($name, ["{$url}/auth/cuentas/callback"], true)->id);
        $client->forceFill(['webhook_secret' => "secreto-{$name}", 'mail_from' => 'notificaciones@'.strtolower($name).'.test'])->save();

        return $client;
    }

    private function withTwoFactor(): string
    {
        $secret = app(Google2FA::class)->generateSecretKey();
        $this->ana->forceFill([
            'two_factor_secret' => encrypt($secret),
            'two_factor_recovery_codes' => encrypt(json_encode(['rescate-1', 'rescate-2'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $secret;
    }

    /** @param  array<string, mixed>  $data */
    private function ask(string $path, array $data, ?Client $system = null, ?string $secret = null): TestResponse
    {
        $system ??= $this->idhyal;
        $body = json_encode($data);
        $headers = CuentasSignature::headers($secret ?? $system->webhook_secret, 'POST', url("api/{$path}"), $system->id, $body);

        return $this->call('POST', "/api/{$path}", server: $this->transformHeadersToServerVars([...$headers, 'Accept' => 'application/json', 'Content-Type' => 'application/json']), content: $body);
    }
}
