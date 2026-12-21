import { Head, Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Bell, Mail, Shield, Sun, User } from 'lucide-react';
import type { ReactNode } from 'react';
import NotificationInboxController from '@/actions/App/Http/Controllers/NotificationInboxController';
import { useCurrentUrl } from '@/hooks/use-current-url';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import NotificationPreferenceController from '@/actions/App/Http/Controllers/Settings/NotificationPreferenceController';

type Item = { title: string; href: string; icon: LucideIcon; count?: number };

/** Mi cuenta: encabezado, navegación lateral y la columna de hojas. */
export default function SettingsLayout({
    title,
    description,
    children,
}: {
    title: string;
    description: string;
    children: ReactNode;
}) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const unread = usePage().props.auth.user?.unread_notifications_count ?? 0;
    const groups: [string, Item[]][] = [
        [
            'Configuración',
            [
                { title: 'Perfil', href: edit().url, icon: User },
                { title: 'Seguridad', href: editSecurity().url, icon: Shield },
                { title: 'Apariencia', href: editAppearance().url, icon: Sun },
                {
                    title: 'Correos',
                    href: NotificationPreferenceController.edit.url(),
                    icon: Mail,
                },
            ],
        ],
        [
            'Actividad',
            [
                {
                    title: 'Notificaciones',
                    href: NotificationInboxController.index.url(),
                    icon: Bell,
                    count: unread,
                },
            ],
        ],
    ];

    return (
        <AppLayout breadcrumbs={[]}>
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-[1020px] flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">Mi cuenta</span>
                    <h1 className="t-h1">{title}</h1>
                    <p className="text-ink-3">{description}</p>
                </div>
                <div className="grid items-start gap-6 lg:grid-cols-[220px_minmax(0,1fr)] lg:gap-10">
                    <nav
                        aria-label="Mi cuenta"
                        className="flex gap-1 overflow-x-auto lg:flex-col lg:gap-4"
                    >
                        {groups.map(([label, items]) => (
                            <div key={label} className="flex gap-1 lg:flex-col">
                                <span className="t-overline hidden px-2.5 pb-1 lg:block">
                                    {label}
                                </span>
                                {items.map((item) => {
                                    const active = isCurrentOrParentUrl(
                                        item.href,
                                    );

                                    return (
                                        <Link
                                            key={item.title}
                                            href={item.href}
                                            aria-current={
                                                active ? 'page' : undefined
                                            }
                                            className={cn(
                                                'flex h-9 shrink-0 items-center gap-2.5 rounded-sm px-2.5 text-sm text-ink-2 hover:bg-sunken',
                                                active &&
                                                    'bg-brand-soft font-medium text-brand-text hover:bg-brand-soft',
                                            )}
                                        >
                                            <item.icon
                                                className="size-4"
                                                aria-hidden
                                            />
                                            {item.title}
                                            {item.count ? (
                                                <span className="ms-auto rounded-full bg-sunken px-1.5 text-xs text-ink-2 tabular-nums">
                                                    {item.count}
                                                </span>
                                            ) : null}
                                        </Link>
                                    );
                                })}
                            </div>
                        ))}
                    </nav>
                    <div className="flex min-w-0 flex-col gap-6">
                        {children}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}

/** Hoja de Mi cuenta: encabezado, cuerpo y pie opcional. */
export function Hoja({
    title,
    aside,
    footer,
    children,
    className,
}: {
    title: ReactNode;
    aside?: ReactNode;
    footer?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'overflow-hidden rounded-md border border-line bg-sheet',
                className,
            )}
        >
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3">
                <h2 className="t-h4">{title}</h2>
                {aside}
            </div>
            <div className="p-5">{children}</div>
            {footer ? (
                <div className="flex flex-wrap items-center justify-end gap-3 border-t border-line bg-sunken px-5 py-3">
                    {footer}
                </div>
            ) : null}
        </section>
    );
}
