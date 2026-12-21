<?php

namespace Tests\Cuentas;

use App\Cuentas\Jobs\SendInvitations;
use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use App\Cuentas\Notifications\Invitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Laravel\Passport\ClientRepository;
use RuntimeException;
use Tests\TestCase;

/** Las invitaciones en bloque salen de una en una, sin pasar de lo que Resend permite. */
class InvitationQueueTest extends TestCase
{
    use RefreshDatabase;

    private Client $conasim;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('CONASIM', ['https://x.test/cb'], true);
        $this->conasim = Client::find($client->id);
        $this->conasim->forceFill(['webhook_secret' => 'secreto', 'mail_from' => 'notificaciones@conasim.test'])->save();
        config(['services.invitaciones' => ['por_segundo' => 2, 'por_dia' => 0]]);
    }

    public function test_waits_between_emails(): void
    {
        Notification::fake();
        $this->queued(5);

        (new SendInvitations)->handle();

        Notification::assertSentTimes(Invitation::class, 5);
        Sleep::assertSleptTimes(5);
        Sleep::assertSlept(fn ($d) => (int) $d->totalMilliseconds === 500, 5);
        $this->assertSame(0, Account::query()->invitationQueue()->count());
    }

    public function test_daily_cap_leaves_the_rest_for_the_next_day(): void
    {
        Notification::fake();
        config(['services.invitaciones.por_dia' => 3]);
        $this->queued(5);

        (new SendInvitations)->handle();
        (new SendInvitations)->handle();
        Notification::assertSentTimes(Invitation::class, 3);
        $this->assertSame(2, Account::query()->invitationQueue()->count());

        $this->travel(25)->hours();
        (new SendInvitations)->handle();
        Notification::assertSentTimes(Invitation::class, 5);
    }

    public function test_only_one_run_sends_at_a_time(): void
    {
        Notification::fake();
        $this->queued(2);
        $lock = Cache::lock('cuentas:invitaciones', 90);
        $lock->get();

        (new SendInvitations)->handle();

        Notification::assertNothingSent();
        $lock->release();
    }

    public function test_a_bad_address_does_not_hold_the_others_and_ends_up_visible(): void
    {
        [$bad, $good] = $this->queued(2);
        $sent = $this->failFor(fn (string $to) => $to === $bad->email);

        (new SendInvitations)->handle();

        $this->assertSame([$good->email], $sent->all());
        $this->assertNotNull($good->fresh()->invited_at);
        $this->assertNull($bad->fresh()->invited_at);
        $this->assertNotNull($bad->fresh()->invitation_queued_at);

        foreach (range(1, 4) as $_) {
            $this->travel(16)->minutes();
            (new SendInvitations)->handle();
        }

        $this->assertNull($bad->fresh()->invitation_queued_at);
        $this->assertSame('buzón rechazado', $bad->fresh()->invitation_error);
        $this->assertDatabaseHas('account_events', ['account_id' => $bad->id, 'action' => 'invitacion_fallida']);
    }

    public function test_pauses_when_mail_itself_is_down_and_nobody_is_lost(): void
    {
        $this->queued(10);
        $down = true;
        $sent = $this->failFor(function () use (&$down) {
            return $down;
        });

        (new SendInvitations)->handle();
        (new SendInvitations)->handle();
        $this->assertSame(3, (int) Account::sum('invitation_attempts'));
        $this->assertSame(10, Account::query()->invitationQueue()->count());

        $down = false;
        $this->travel(16)->minutes();
        (new SendInvitations)->handle();
        $this->assertCount(10, $sent);
        $this->assertSame(0, Account::whereNotNull('invitation_error')->count());
    }

    public function test_stopping_the_queue_returns_people_to_uninvited(): void
    {
        Queue::fake();
        $this->queued(3);
        $admin = Account::create(['name' => 'Admin', 'email' => 'admin@conasim.test', 'is_admin' => true]);
        $admin->forceFill(['password' => 'x', 'two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();

        $this->withoutVite()->actingAs($admin)->get('/usuarios?estado=en_cola')
            ->assertInertia(fn ($page) => $page->where('cola.pendientes', 3)->where('sin_invitar', 0)->where('conteos.en_cola', 3)->has('usuarios.data', 3));

        $this->actingAs($admin)->post('/usuarios/invitaciones/detener')->assertSessionHas('status', 'Se detuvo el envío: 3 invitaciones no salieron.');

        $this->withoutVite()->actingAs($admin)->get('/usuarios')
            ->assertInertia(fn ($page) => $page->where('cola.pendientes', 0)->where('sin_invitar', 3));
    }

    /** @return Collection<int, Account> */
    private function queued(int $count): Collection
    {
        return collect(range(1, $count))->map(function (int $n) {
            $account = Account::create(['name' => "Persona {$n}", 'email' => "p{$n}@conasim.test"]);
            $account->systems()->attach($this->conasim->id);
            $account->forceFill(['invitation_queued_at' => now()])->saveQuietly();

            return $account;
        });
    }

    /** Falla el envío a quien diga $when; devuelve a quiénes sí les llegó. */
    private function failFor(callable $when): Collection
    {
        $sent = collect();
        Event::listen(MessageSending::class, function (MessageSending $e) use ($when) {
            if ($when($e->message->getTo()[0]->getAddress())) {
                throw new RuntimeException('buzón rechazado');
            }
        });
        Event::listen(MessageSent::class, fn (MessageSent $e) => $sent->push($e->message->getTo()[0]->getAddress()));

        return $sent;
    }
}
