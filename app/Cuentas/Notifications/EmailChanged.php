<?php

namespace App\Cuentas\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al correo anterior: si no fue la persona, lo sabrá. */
class EmailChanged extends Notification
{
    public function __construct(public string $newEmail) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Cambió el correo de tu cuenta')
            ->line("Un administrador cambió el correo de tu cuenta a {$this->newEmail}.")
            ->line('Desde ahora entras con ese correo. Si no lo esperabas, avisa a quien administra los usuarios.');
    }
}
