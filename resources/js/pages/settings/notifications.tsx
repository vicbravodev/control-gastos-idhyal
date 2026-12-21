import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import SettingsLayout, { Hoja } from '@/layouts/settings/layout';
import NotificationPreferenceController from '@/actions/App/Http/Controllers/Settings/NotificationPreferenceController';

type Topic = { key: string; label: string; mail: boolean };

/** Qué avisos llegan también por correo. La campana siempre los muestra. */
export default function NotificationPreferences({
    topics,
}: {
    topics: Topic[];
}) {
    const form = useForm<{ mail: Record<string, boolean> }>({
        mail: Object.fromEntries(topics.map((t) => [t.key, t.mail])),
    });
    const on = Object.values(form.data.mail).filter(Boolean).length;

    return (
        <SettingsLayout
            title="Correos"
            description="Elige qué avisos te llegan también por correo."
        >
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(NotificationPreferenceController.update.url(), {
                        preserveScroll: true,
                    });
                }}
            >
                <Hoja
                    title="Avisos por correo"
                    aside={
                        <span className="text-[13px] text-ink-3 tabular-nums">
                            {on} de {topics.length} por correo
                        </span>
                    }
                    footer={
                        <Button
                            type="submit"
                            disabled={form.processing || !form.isDirty}
                        >
                            Guardar
                        </Button>
                    }
                >
                    <p className="mb-4 text-sm text-ink-3">
                        La campana siempre te muestra todos tus avisos. Aquí
                        solo eliges cuáles quieres además en tu correo.
                    </p>
                    <ul className="divide-y divide-line rounded-sm border border-line">
                        {topics.map((t) => (
                            <li key={t.key}>
                                <label className="flex min-h-12 cursor-pointer items-center gap-3 px-4 py-2.5">
                                    <Checkbox
                                        checked={form.data.mail[t.key]}
                                        onCheckedChange={(v) =>
                                            form.setData('mail', {
                                                ...form.data.mail,
                                                [t.key]: v === true,
                                            })
                                        }
                                    />
                                    <span className="flex-1 text-sm font-medium">
                                        {t.label}
                                    </span>
                                    <span className="text-[13px] text-ink-3">
                                        {form.data.mail[t.key]
                                            ? 'Campana y correo'
                                            : 'Solo campana'}
                                    </span>
                                </label>
                            </li>
                        ))}
                    </ul>
                </Hoja>
            </form>
        </SettingsLayout>
    );
}
