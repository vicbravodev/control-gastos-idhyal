<?php

namespace App\Cuentas\Notifications;

use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Correo para crear (o volver a crear) la contraseña. En cola: se pueden mandar cientos de una vez. */
class Invitation extends Notification implements ShouldQueue
{
    use Queueable;

    /** @return list<string> */
    public function via(Account $account): array
    {
        return ['mail'];
    }

    public function toMail(Account $account): MailMessage
    {
        $url = route('password.reset', [
            'token' => Password::broker()->createToken($account),
            'email' => $account->email,
        ]);

        $mail = (new MailMessage)
            ->subject('Crea tu contraseña')
            ->greeting("Hola, {$account->name}")
            ->line('Ya tienes cuenta para entrar a: '.$account->systems->pluck('name')->join(', ', ' y ').'.')
            ->line('Con la misma contraseña entras a todos.')
            ->action('Crear contraseña', $url)
            ->line('El enlace vence en 24 horas. Si vence, pide otro a quien administra los usuarios.');

        $sender = self::sender($account);

        if ($sender === null) {
            return $mail;
        }

        // Logo y colores de la empresa que invita; se regresan a los de siempre al enviarse (CuentasServiceProvider).
        $key = strtolower($sender->name);
        if (config("brand.brands.{$key}") !== null) {
            config(['brand.key' => $key]);
        }

        return $mail->from($sender->mail_from, $sender->name);
    }

    /**
     * Cada empresa invita desde su dominio: el sistema cuyo remitente comparte dominio con el correo de la
     * persona, o si no, el primero al que tiene acceso. Sin ninguno, el remitente por defecto.
     */
    public static function sender(Account $account): ?Client
    {
        $systems = $account->systems->whereNotNull('mail_from')->sortBy('name');
        $domain = Str::after($account->email, '@');

        return $systems->first(fn (Client $c) => Str::after($c->mail_from, '@') === $domain) ?? $systems->first();
    }
}
