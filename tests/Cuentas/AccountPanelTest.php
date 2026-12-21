<?php

namespace Tests\Cuentas;

use App\Cuentas\Jobs\NotifySystem;
use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use App\Cuentas\Notifications\EmailChanged;
use App\Cuentas\Notifications\Invitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Passport\ClientRepository;
use Tests\TestCase;

class AccountPanelTest extends TestCase
{
    use RefreshDatabase;

    private Account $admin;

    private Client $idhyal;

    private Client $conasim;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Http::preventStrayRequests();

        $this->idhyal = $this->makeSystem('Gastos IDHYAL', 'https://gastos.idhyal.test');
        $this->conasim = $this->makeSystem('Gastos CONASIM', 'https://gastos.conasim.test');
        $this->admin = Account::create(['name' => 'Admin', 'email' => 'admin@idhyal.test', 'is_admin' => true]);
        $this->admin->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
    }

    public function test_only_admins_with_two_factor_reach_the_panel(): void
    {
        $person = Account::create(['name' => 'Ana', 'email' => 'ana@idhyal.test']);
        $this->actingAs($person)->get('/usuarios')->assertForbidden();

        $this->admin->forceFill(['two_factor_confirmed_at' => null])->save();
        $this->actingAs($this->admin)->get('/usuarios')->assertRedirect('/settings/security');
    }

    public function test_each_company_invites_from_its_own_domain_and_brand(): void
    {
        $this->idhyal->forceFill(['mail_from' => 'notificaciones@idhyal.com', 'name' => 'IDHYAL'])->save();
        $this->conasim->forceFill(['mail_from' => 'notificaciones@conasim.com', 'name' => 'CONASIM'])->save();
        $both = Account::create(['name' => 'Ana', 'email' => 'ana@conasim.com']);
        $both->systems()->attach([$this->idhyal->id, $this->conasim->id]);

        $mail = (new Invitation)->toMail($both->fresh());

        $this->assertSame(['notificaciones@conasim.com', 'CONASIM'], $mail->from);
        $this->assertSame('conasim', config('brand.key'));

        Mail::raw('x', fn ($m) => $m->to('d@e.f'));
        $this->assertSame('idhyal', config('brand.key'));
    }

    public function test_a_system_without_its_own_brand_invites_with_its_domains_brand(): void
    {
        $this->conasim->forceFill(['mail_from' => 'notificaciones@conasim.com', 'name' => 'Informes CONASIM'])->save();
        $ana = Account::create(['name' => 'Ana', 'email' => 'ana@gmail.com']);
        $ana->systems()->attach($this->conasim->id);

        $mail = (new Invitation)->toMail($ana->fresh());

        $this->assertSame(['notificaciones@conasim.com', 'Informes CONASIM'], $mail->from);
        $this->assertSame('conasim', config('brand.key'));
    }

    public function test_adding_a_person_invites_them_and_tells_each_chosen_system(): void
    {
        Http::fake();
        $this->actingAs($this->admin)->post('/usuarios', [
            'name' => 'Ana',
            'email' => ' Ana@IDHYAL.test ',
            'sistemas' => [$this->idhyal->id, $this->conasim->id],
        ])->assertSessionHasNoErrors()->assertRedirect('/usuarios');

        $ana = Account::where('email', 'ana@idhyal.test')->firstOrFail();
        Notification::assertSentTo($ana, Invitation::class);
        $this->assertTrue($ana->canEnter($this->conasim));

        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://gastos.conasim.test/cuentas/aviso'
            && $r['cuentas_id'] === $ana->uuid
            && $r['activo'] === true
            && hash_equals(hash_hmac('sha256', $r->header('X-Cuentas-Timestamp')[0].'.'.$r->body(), 'secreto-Gastos CONASIM'), $r->header('X-Cuentas-Firma')[0]));
        $this->assertDatabaseHas('account_events', ['account_id' => $ana->id, 'action' => 'alta', 'actor_id' => $this->admin->id]);
    }

    public function test_removing_a_system_cuts_its_access_and_tells_it(): void
    {
        Http::fake();
        $ana = Account::create(['name' => 'Ana', 'email' => 'ana@idhyal.test']);
        $ana->systems()->attach([$this->idhyal->id, $this->conasim->id]);

        $this->actingAs($this->admin)->put("/usuarios/{$ana->id}", [
            'name' => 'Ana', 'email' => 'ana.nueva@idhyal.test', 'sistemas' => [$this->idhyal->id],
        ])->assertSessionHasNoErrors()->assertRedirect('/usuarios');

        $this->assertFalse($ana->fresh()->canEnter($this->conasim));
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://gastos.conasim.test') && $r['activo'] === false && $r['version'] === 2);
        Notification::assertSentOnDemand(EmailChanged::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'ana@idhyal.test');
    }

    public function test_deactivating_closes_everything_but_keeps_the_record(): void
    {
        Http::fake();
        $ana = Account::create(['name' => 'Ana', 'email' => 'ana@idhyal.test']);
        $ana->systems()->attach($this->idhyal->id);

        $this->actingAs($this->admin)->post("/usuarios/{$ana->id}/baja")->assertRedirect();

        $this->assertNotNull($ana->fresh()->deactivated_at);
        Http::assertSent(fn (HttpRequest $r) => $r['cuentas_id'] === $ana->uuid && $r['activo'] === false);

        $ana->forceFill(['password' => 'contrasena-larga-1'])->save();
        auth()->logout();
        $this->post('/login', ['email' => 'ana@idhyal.test', 'password' => 'contrasena-larga-1']);
        $this->assertGuest();
    }

    public function test_admin_cannot_lock_themselves_out(): void
    {
        $this->actingAs($this->admin)->post("/usuarios/{$this->admin->id}/baja")->assertSessionHasErrors('baja');
        $this->actingAs($this->admin)->put("/usuarios/{$this->admin->id}", [
            'name' => 'Admin', 'email' => 'admin@idhyal.test', 'is_admin' => false,
        ])->assertSessionHasErrors('is_admin');
        $this->assertNull($this->admin->fresh()->deactivated_at);
    }

    public function test_a_system_that_does_not_answer_is_retried(): void
    {
        Http::fake(['*' => Http::response(status: 503)]);
        $ana = Account::create(['name' => 'Ana', 'email' => 'ana@idhyal.test']);

        $this->expectException(RequestException::class);
        (new NotifySystem($this->idhyal->id, $ana->id))->handle();
    }

    public function test_the_invitation_link_sets_the_password_and_lets_them_in(): void
    {
        $ana = Account::create(['name' => 'Ana', 'email' => 'ana@idhyal.test']);
        $token = Password::broker()->createToken($ana);

        $this->post('/reset-password', [
            'token' => $token, 'email' => 'ana@idhyal.test',
            'password' => 'contrasena-larga-1', 'password_confirmation' => 'contrasena-larga-1',
        ])->assertSessionHasNoErrors();

        $this->post('/login', ['email' => 'ana@idhyal.test', 'password' => 'contrasena-larga-1'])->assertRedirect('/');
        $this->assertAuthenticatedAs($ana);
    }

    public function test_unticking_only_a_system_still_sends_a_newer_version(): void
    {
        Http::fake();
        $ana = Account::create(['name' => 'Ana', 'email' => 'ana@idhyal.test']);
        $ana->systems()->attach([$this->idhyal->id, $this->conasim->id]);

        $this->actingAs($this->admin)->put("/usuarios/{$ana->id}", [
            'name' => 'Ana', 'email' => 'ana@idhyal.test', 'sistemas' => [$this->idhyal->id],
        ])->assertSessionHasNoErrors();

        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://gastos.conasim.test') && $r['activo'] === false && $r['version'] === 2);
    }

    public function test_bad_ids_are_rejected_not_crashing(): void
    {
        $this->actingAs($this->admin)->get('/usuarios/abc')->assertNotFound();
        $this->actingAs($this->admin)->post('/usuarios', ['name' => 'B', 'email' => 'b@idhyal.test', 'sistemas' => ['nope']])
            ->assertSessionHasErrors('sistemas.0');
    }

    private function makeSystem(string $name, string $url): Client
    {
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient($name, [$url.'/auth/cuentas/callback'], true);
        $client = Client::find($client->id);
        $client->forceFill(['webhook_secret' => "secreto-{$name}"])->save();

        return $client;
    }
}
