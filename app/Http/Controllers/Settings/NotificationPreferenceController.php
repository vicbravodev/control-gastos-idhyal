<?php

namespace App\Http\Controllers\Settings;

use App\Enums\NotificationTopic;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Qué avisos le llegan por correo a cada persona. La campana siempre los muestra.
 */
class NotificationPreferenceController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/notifications', [
            'topics' => self::topicsFor($request->user()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mail' => ['required', 'array'],
            'mail.*' => ['boolean'],
        ]);
        $request->merge(['topics' => array_keys($data['mail'])])->validate([
            'topics.*' => [Rule::enum(NotificationTopic::class)],
        ]);

        /** @var User $user */
        $user = $request->user();
        $prefs = $user->notification_preferences ?? [];
        $prefs['mail'] = array_merge($prefs['mail'] ?? [], array_map(fn ($v): bool => (bool) $v, $data['mail']));
        $user->forceFill(['notification_preferences' => $prefs])->save();

        return back()->with('status', __('Preferencias de avisos guardadas.'));
    }

    /**
     * Para la hoja de Notificaciones en Mi cuenta.
     *
     * @return list<array{key: string, label: string, mail: bool}>
     */
    public static function topicsFor(User $user): array
    {
        return array_map(fn (NotificationTopic $t): array => [
            'key' => $t->value,
            'label' => $t->label(),
            'mail' => $user->wantsMailFor($t),
        ], NotificationTopic::cases());
    }
}
