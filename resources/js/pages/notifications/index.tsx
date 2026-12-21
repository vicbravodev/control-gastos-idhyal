import { Form, Link, router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import NotificationInboxController from '@/actions/App/Http/Controllers/NotificationInboxController';
import { PaginationNav } from '@/components/pagination-nav';
import { Button } from '@/components/ui/button';
import SettingsLayout from '@/layouts/settings/layout';
import { cn } from '@/lib/utils';

type Row = {
    id: string;
    read_at: string | null;
    created_at: string | null;
    title: string;
    body_lines: string[];
    expense_request_id: number | null;
    folio: string | null;
};

type Paginator = {
    data: Row[];
    links: { url: string | null; label: string; active: boolean }[];
    last_page: number;
    current_page: number;
    total: number;
};

function when(iso: string | null): string {
    return iso
        ? new Intl.DateTimeFormat('es-MX', {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(new Date(iso))
        : '';
}

/** Hoy, Ayer o Antes, según el día local. */
function bucket(iso: string | null): string {
    if (!iso) {
        return 'Antes';
    }

    const day = (d: Date) =>
        new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
    const diff = (day(new Date()) - day(new Date(iso))) / 86_400_000;

    return diff <= 0 ? 'Hoy' : diff === 1 ? 'Ayer' : 'Antes';
}

export default function NotificationsIndex({
    notifications,
    filter,
    counts,
}: {
    notifications: Paginator;
    filter: 'all' | 'unread';
    counts: { all: number; unread: number };
}) {
    const groups: [string, Row[]][] = [];

    for (const row of notifications.data) {
        const b = bucket(row.created_at);
        const last = groups.at(-1);

        if (last && last[0] === b) {
            last[1].push(row);
        } else {
            groups.push([b, [row]]);
        }
    }

    const chip = (value: 'all' | 'unread', label: string, n: number) => (
        <button
            type="button"
            aria-pressed={filter === value}
            onClick={() =>
                router.get(
                    NotificationInboxController.index.url(),
                    value === 'unread' ? { filter: 'unread' } : {},
                    { preserveScroll: true },
                )
            }
            className="group inline-flex h-8 items-center gap-1.5 rounded-sm border border-line-strong bg-sheet px-2.5 text-sm aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-sheet"
        >
            {label}
            <span className="text-ink-3 tabular-nums group-aria-pressed:text-sheet/70">
                {n}
            </span>
        </button>
    );

    return (
        <SettingsLayout
            title="Notificaciones"
            description="Avisos de tus solicitudes de gasto y tareas pendientes."
        >
            <section className="overflow-hidden rounded-md border border-line bg-sheet">
                <div className="flex flex-wrap items-center gap-2 border-b border-line px-5 py-3">
                    {chip('all', 'Todas', counts.all)}
                    {chip('unread', 'Sin leer', counts.unread)}
                    <Form
                        {...NotificationInboxController.markAllRead.form.post()}
                        options={{ preserveScroll: true }}
                        className="ms-auto"
                    >
                        {({ processing }) => (
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                disabled={processing || counts.unread === 0}
                            >
                                <Check />
                                Marcar todas como leídas
                            </Button>
                        )}
                    </Form>
                </div>

                {notifications.data.length === 0 ? (
                    <div className="px-6 py-16 text-center">
                        <h3 className="t-h3">
                            {filter === 'unread'
                                ? 'Nada sin leer'
                                : 'Sin notificaciones'}
                        </h3>
                        <p className="text-ink-3">
                            Aquí aparecen los avisos de tus solicitudes.
                        </p>
                    </div>
                ) : (
                    groups.map(([label, rows]) => (
                        <div key={label}>
                            <div className="t-overline border-b border-line bg-sunken px-5 py-2">
                                {label}
                            </div>
                            <ul className="divide-y divide-line border-b border-line">
                                {rows.map((row) => {
                                    const unread = row.read_at === null;
                                    const lines = row.body_lines.filter(
                                        (l) =>
                                            !row.folio ||
                                            l !== `Folio: ${row.folio}`,
                                    );

                                    return (
                                        <li
                                            key={row.id}
                                            className={cn(
                                                'relative flex flex-col gap-2 py-3.5 pr-5 pl-10',
                                                unread && 'bg-brand-soft/60',
                                            )}
                                        >
                                            {unread ? (
                                                <span
                                                    className="absolute top-5 left-5 size-2 rounded-full bg-brand"
                                                    aria-label="Sin leer"
                                                />
                                            ) : null}
                                            <div className="flex flex-wrap items-baseline justify-between gap-x-4">
                                                <b className="font-semibold">
                                                    {row.title}
                                                </b>
                                                <span className="text-[13px] text-ink-3 tabular-nums">
                                                    {when(row.created_at)}
                                                </span>
                                            </div>
                                            {lines.length ? (
                                                <p className="text-sm text-ink-2">
                                                    {lines.join(' ')}
                                                </p>
                                            ) : null}
                                            <div className="flex flex-wrap items-center gap-3">
                                                {row.folio ? (
                                                    <span className="t-folio">
                                                        {row.folio}
                                                    </span>
                                                ) : null}
                                                {row.expense_request_id !==
                                                null ? (
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        <Link
                                                            href={ExpenseRequestController.show.url(
                                                                row.expense_request_id,
                                                            )}
                                                        >
                                                            Ver solicitud
                                                        </Link>
                                                    </Button>
                                                ) : null}
                                                {unread ? (
                                                    <Form
                                                        {...NotificationInboxController.markRead.form.post(
                                                            { id: row.id },
                                                        )}
                                                        options={{
                                                            preserveScroll: true,
                                                        }}
                                                    >
                                                        {({ processing }) => (
                                                            <button
                                                                type="submit"
                                                                disabled={
                                                                    processing
                                                                }
                                                                className="text-sm font-medium text-brand-text hover:underline"
                                                            >
                                                                Marcar leída
                                                            </button>
                                                        )}
                                                    </Form>
                                                ) : null}
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        </div>
                    ))
                )}

                <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                    <span className="text-[13px] text-ink-3">
                        {notifications.total}{' '}
                        {notifications.total === 1
                            ? 'notificación'
                            : 'notificaciones'}{' '}
                        · las más recientes primero
                    </span>
                    {notifications.last_page > 1 ? (
                        <PaginationNav
                            links={notifications.links}
                            currentPage={notifications.current_page}
                            lastPage={notifications.last_page}
                        />
                    ) : null}
                </div>
            </section>
            <p className="text-[13px] text-ink-3">
                Cada aviso también te llega por correo. Aquí se quedan aunque
                borres el correo.
            </p>
        </SettingsLayout>
    );
}
