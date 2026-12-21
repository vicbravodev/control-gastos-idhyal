<?php

namespace App\Cuentas\Jobs;

use App\Cuentas\Models\Account;
use App\Cuentas\Notifications\Invitation;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Throwable;

/**
 * Manda las invitaciones en cola (accounts.invitation_queued_at) de una en una, sin pasar del límite por segundo
 * ni del diario de Resend. Corre al encolar y cada minuto; el candado deja que solo una corrida envíe a la vez.
 */
class SendInvitations implements ShouldQueue
{
    use Queueable;

    private const PAUSE = 'cuentas:invitaciones:pausa';

    private const MAX_ATTEMPTS = 5;

    public int $tries = 1;

    // Menos que el retry_after de la cola (90) y que el candado; deja de tomar gente a los 40.
    public int $timeout = 80;

    public function handle(): void
    {
        $lock = Cache::lock('cuentas:invitaciones', 90);
        if (! $lock->get()) {
            return;
        }

        try {
            $this->send();
        } finally {
            $lock->release();
        }
    }

    private function send(): void
    {
        if (self::pausedUntil() !== null) {
            return;
        }

        $brand = config('brand.key');
        $gap = (int) (1_000_000 / max(1, (int) config('services.invitaciones.por_segundo')));
        $until = microtime(true) + 40;
        $sent = $failuresInARow = 0;

        foreach (Account::query()->invitationQueue()->limit(self::remainingToday() ?? 500)->pluck('id') as $id) {
            // Se vuelve a leer: pudieron detener la cola, darla de baja o invitarla a mano mientras tanto.
            $account = Account::query()->invitationQueue()->with('systems')->find($id);
            if ($account === null) {
                continue;
            }
            if (microtime(true) >= $until) {
                return;
            }

            try {
                $account->notifyNow(new Invitation);
                $account->markInvited();
                $sent++;
                $failuresInARow = 0;
            } catch (Throwable $e) {
                report($e);
                config(['brand.key' => $brand]); // el correo que falló dejó puesta la marca de su empresa
                $this->retryLater($account, $e);
                $failuresInARow++;
            }

            if ($failuresInARow >= 3) {
                break;
            }
            Sleep::usleep($gap);
        }

        // Falla el correo, no una dirección: se espera en vez de gastarle los intentos a todos.
        if ($failuresInARow >= 3 || ($failuresInARow > 0 && $sent === 0)) {
            Cache::put(self::PAUSE, now()->addMinutes(15)->toIso8601String(), now()->addMinutes(15));
        }
    }

    /** Vuelve al final de la cola; al quinto intento sale de ella con el motivo a la vista. */
    private function retryLater(Account $account, Throwable $e): void
    {
        $attempts = $account->invitation_attempts + 1;
        $gaveUp = $attempts >= self::MAX_ATTEMPTS;

        $account->forceFill([
            'invitation_attempts' => $attempts,
            'invitation_error' => Str::limit($e->getMessage(), 240),
            'invitation_queued_at' => $gaveUp ? null : now(),
        ])->saveQuietly();

        if ($gaveUp) {
            DB::table('account_events')->insert(['account_id' => $account->id, 'action' => 'invitacion_fallida', 'created_at' => now()]);
        }
    }

    /** Cuántas caben todavía en las últimas 24 horas; null si no hay tope. */
    public static function remainingToday(): ?int
    {
        $perDay = (int) config('services.invitaciones.por_dia');

        return $perDay > 0 ? max(0, $perDay - Account::where('invited_at', '>', now()->subDay())->count()) : null;
    }

    public static function pausedUntil(): ?CarbonInterface
    {
        $until = Cache::get(self::PAUSE);

        return $until === null ? null : Date::parse($until);
    }
}
