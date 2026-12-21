<?php

namespace Tests\Cuentas;

use App\Cuentas\Jobs\NotifySystem;
use App\Cuentas\Jobs\SendInvitations;
use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use App\Cuentas\Notifications\Invitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Laravel\Passport\ClientRepository;
use Tests\TestCase;

/** Alta masiva desde un archivo, sin correos, y las invitaciones después, cuando el equipo decida. */
class BulkOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private Client $idhyal;

    private Client $conasim;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Queue::fake();

        $this->idhyal = $this->makeSystem('IDHYAL', 'notificaciones@idhyal.test');
        $this->conasim = $this->makeSystem('CONASIM', 'notificaciones@conasim.test');
        $this->file = tempnam(sys_get_temp_dir(), 'imp').'.csv';
        file_put_contents($this->file, implode("\n", [
            'First Name [Required],Last Name [Required],Email Address [Required]',
            'ANA MARÍA,PÉREZ,Ana.Perez@conasim.test',
            'Luis,Gómez,luis@idhyal.test',
            'Cobranza,Idhyal,cobranza@idhyal.test',
            'Eva,Ruiz,eva@otro.test',
            'Ana,Otra,ana.perez@conasim.test',
            'Sin,Correo,no-es-correo',
        ]));
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->artisan('cuentas:importar', ['archivo' => $this->file, '--prueba' => true])->assertSuccessful();

        $this->assertSame(0, Account::count());
        Queue::assertNothingPushed();
    }

    public function test_import_maps_system_by_domain_skips_shared_mailboxes_and_sends_no_mail(): void
    {
        $this->artisan('cuentas:importar', ['archivo' => $this->file])->assertSuccessful();

        $this->assertEqualsCanonicalizing(['ana.perez@conasim.test', 'luis@idhyal.test', 'eva@otro.test'], Account::pluck('email')->all());

        $ana = Account::where('email', 'ana.perez@conasim.test')->first();
        $this->assertSame('Ana María Pérez', $ana->name);
        $this->assertSame([$this->conasim->id], $ana->systems->pluck('id')->all());
        $this->assertSame([], Account::where('email', 'eva@otro.test')->first()->systems->all());
        $this->assertNull($ana->invited_at);

        Notification::assertNothingSent();
        Queue::assertPushed(NotifySystem::class, 2); // Ana a CONASIM y Luis a IDHYAL; Eva no entra a ninguno

        // Correrlo otra vez no duplica a nadie, pero repite el aviso por si alguno falló.
        $this->artisan('cuentas:importar', ['archivo' => $this->file])->assertSuccessful();
        $this->assertSame(3, Account::count());
        Queue::assertPushed(NotifySystem::class, 4);
    }

    public function test_a_named_system_goes_to_everyone_and_is_added_to_who_already_existed(): void
    {
        $informes = $this->makeSystem('Informes CONASIM', 'notificaciones@conasim.test');
        $informes->forceFill(['manages_access' => false])->save();

        // Por dominio, Informes no se cuela aunque comparta dominio con CONASIM.
        $this->artisan('cuentas:importar', ['archivo' => $this->file])->assertSuccessful();
        $ana = Account::where('email', 'ana.perez@conasim.test')->first();
        $this->assertSame([$this->conasim->id], $ana->systems->pluck('id')->all());
        $version = $ana->version;

        $this->artisan('cuentas:importar', ['archivo' => $this->file, '--sistema' => 'Informes CONASIM'])->assertSuccessful();

        $this->assertEqualsCanonicalizing([$this->conasim->id, $informes->id], $ana->fresh()->systems->pluck('id')->all());
        $this->assertSame($version + 1, $ana->fresh()->version);
        $this->assertEqualsCanonicalizing([$informes->id], Account::where('email', 'eva@otro.test')->first()->systems->pluck('id')->all());
        Queue::assertPushed(NotifySystem::class, fn (NotifySystem $job) => $job->clientId === $informes->id && $job->accountId === $ana->id);

        $this->artisan('cuentas:importar', ['archivo' => $this->file, '--sistema' => 'No existe'])->assertFailed();
    }

    public function test_invite_all_uninvited_of_one_system_then_resend_a_selection(): void
    {
        $this->artisan('cuentas:importar', ['archivo' => $this->file]);
        $admin = $this->admin();
        $ana = Account::where('email', 'ana.perez@conasim.test')->first();
        $luis = Account::where('email', 'luis@idhyal.test')->first();
        $eva = Account::where('email', 'eva@otro.test')->first();

        $this->actingAs($admin)->post('/usuarios/invitaciones', ['todos' => true, 'sistema' => $this->conasim->id])
            ->assertSessionHas('status', '1 invitación en cola: sale en un momento.');
        Queue::assertPushed(SendInvitations::class, 1);
        Notification::assertNothingSent();
        $this->sendQueue();
        Notification::assertSentTo($ana, Invitation::class);
        Notification::assertNotSentTo($luis, Invitation::class);
        $this->assertNotNull($ana->fresh()->invited_at);

        // «Todos» no repite a quien ya se invitó, ni a quien no entra a ningún sistema, ni al admin con contraseña.
        $this->actingAs($admin)->post('/usuarios/invitaciones', ['todos' => true]);
        $this->sendQueue();
        Notification::assertSentToTimes($ana, Invitation::class, 1);
        Notification::assertSentTo($luis, Invitation::class);
        Notification::assertNotSentTo([$eva, $admin], Invitation::class);

        // Por selección sí se reenvía.
        $this->actingAs($admin)->post('/usuarios/invitaciones', ['ids' => [$ana->id, $eva->id]]);
        $this->sendQueue();
        Notification::assertSentToTimes($ana, Invitation::class, 2);
        Notification::assertNotSentTo($eva, Invitation::class);

        // Sin selección y sin «todos», no manda nada.
        $this->actingAs($admin)->post('/usuarios/invitaciones', [])->assertSessionHasErrors('ids');
    }

    public function test_panel_filters_by_invitation_state(): void
    {
        $this->artisan('cuentas:importar', ['archivo' => $this->file]);
        Account::where('email', 'luis@idhyal.test')->first()->invite();

        $admin = $this->admin();

        $this->withoutVite()->actingAs($admin)->get('/usuarios?estado=sin_invitar')
            ->assertInertia(fn ($page) => $page
                ->where('sin_invitar', 1)
                ->where('conteos.sin_invitar', 1)
                ->where('conteos.sin_sistema', 1)
                ->where('usuarios.data', fn ($rows) => collect($rows)->pluck('correo')->all() === ['ana.perez@conasim.test']));

        // Quien no entra a ningún sistema no se puede invitar: va en su propia ficha.
        $this->withoutVite()->actingAs($admin)->get('/usuarios?estado=sin_sistema')
            ->assertInertia(fn ($page) => $page
                ->where('usuarios.data', fn ($rows) => collect($rows)->pluck('correo')->all() === ['eva@otro.test']));
    }

    private function sendQueue(): void
    {
        Sleep::fake();
        (new SendInvitations)->handle();
    }

    private function admin(): Account
    {
        $admin = Account::create(['name' => 'Admin', 'email' => 'admin@idhyal.test', 'is_admin' => true]);
        $admin->forceFill(['password' => 'x', 'two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $admin->systems()->attach($this->idhyal->id);

        return $admin;
    }

    private function makeSystem(string $name, string $from): Client
    {
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient($name, ['https://x.test/cb'], true);
        $client = Client::find($client->id);
        $client->forceFill(['webhook_secret' => "secreto-{$name}", 'mail_from' => $from])->save();

        return $client;
    }
}
