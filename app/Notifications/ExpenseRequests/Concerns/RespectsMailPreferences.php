<?php

namespace App\Notifications\ExpenseRequests\Concerns;

use App\Enums\NotificationTopic;
use App\Models\User;

/**
 * No manda el correo si la persona lo apagó en Mi cuenta. La campana siempre llega.
 */
trait RespectsMailPreferences
{
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($channel !== 'mail' || ! $notifiable instanceof User) {
            return true;
        }

        $topic = NotificationTopic::for($this);

        return $topic === null || $notifiable->wantsMailFor($topic);
    }
}
