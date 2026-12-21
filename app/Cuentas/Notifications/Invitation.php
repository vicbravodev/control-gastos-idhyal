<?php

namespace App\Cuentas\Notifications;

use App\Cuentas\Models\Account;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;

/** Correo para crear (o volver a crear) la contraseña. */
class Invitation extends Notification
{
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

        return (new MailMessage)
            ->subject('Crea tu contraseña')
            ->greeting("Hola, {$account->name}")
            ->line('Ya tienes cuenta para entrar a: '.$account->systems->pluck('name')->join(', ', ' y ').'.')
            ->line('Con la misma contraseña entras a todos.')
            ->action('Crear contraseña', $url)
            ->line('El enlace vence en 24 horas. Si vence, pide otro a quien administra los usuarios.');
    }
}
