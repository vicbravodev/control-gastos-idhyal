<?php

namespace App\Cuentas\Notifications;

use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Enlace que la persona pidió con «olvidé mi contraseña», con la marca y el dominio del sistema donde lo pidió. */
class PasswordLink extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Client $system) {}

    /** @return list<string> */
    public function via(Account $account): array
    {
        return ['mail'];
    }

    public function toMail(Account $account): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Crea una nueva contraseña')
            ->greeting("Hola, {$account->name}")
            ->line("Recibimos una solicitud para crear una nueva contraseña para {$this->system->name}.")
            ->line('Es la misma contraseña para todos los sistemas a los que entras.')
            ->action('Crear contraseña', $this->system->passwordUrl($account))
            ->line('El enlace vence en 24 horas. Si no lo pediste tú, puedes ignorar este correo.');

        return $this->system->brandMail($mail);
    }
}
