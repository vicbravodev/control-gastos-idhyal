import { Head, Link, router } from '@inertiajs/react';
import { Lock, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import DepartmentController from '@/actions/App/Http/Controllers/Admin/DepartmentController';
import RegionController from '@/actions/App/Http/Controllers/Admin/RegionController';
import StateController from '@/actions/App/Http/Controllers/Admin/StateController';
import ConfirmationDialog from '@/components/confirmation-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

export type CatalogCounts = {
    departments: number;
    regions: number;
    states: number;
};
type Tab = keyof CatalogCounts;

const TABS: { key: Tab; label: string; href: () => string }[] = [
    {
        key: 'departments',
        label: 'Departamentos',
        href: () => DepartmentController.index.url(),
    },
    {
        key: 'regions',
        label: 'Regiones',
        href: () => RegionController.index.url(),
    },
    {
        key: 'states',
        label: 'Estados',
        href: () => StateController.index.url(),
    },
];

type Row = { id: number; name: string; code: string | null };

export type Column<T> = {
    label: string;
    align?: 'right';
    cell: (row: T) => ReactNode;
    className?: string;
};

/**
 * "Catálogos de organización": pestañas, lista con búsqueda y panel de alta o edición al lado.
 * Lo usan departamentos, regiones y estados.
 */
export function CatalogPage<T extends Row>({
    tab,
    counts,
    intro,
    rows,
    columns,
    footer,
    lockNote,
    canDelete,
    deleteUrl,
    panel,
}: {
    tab: Tab;
    counts: CatalogCounts;
    intro: string;
    rows: T[];
    columns: Column<T>[];
    footer: (shown: T[]) => ReactNode;
    lockNote: string;
    canDelete: (row: T) => boolean;
    deleteUrl: (row: T) => string;
    panel: (editing: T | null, done: () => void) => ReactNode;
}) {
    const [search, setSearch] = useState('');
    const [editing, setEditing] = useState<T | null>(null);
    const [toDelete, setToDelete] = useState<T | null>(null);
    const [deleting, setDeleting] = useState(false);
    const title = TABS.find((t) => t.key === tab)!.label;

    const q = search.trim().toLocaleLowerCase('es');
    const shown = rows.filter(
        (r) =>
            !q ||
            r.name.toLocaleLowerCase('es').includes(q) ||
            (r.code ?? '').toLocaleLowerCase('es').includes(q),
    );

    return (
        <AppLayout
            breadcrumbs={[
                { title, href: TABS.find((t) => t.key === tab)!.href() },
            ]}
        >
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">
                        Administración · Organización
                    </span>
                    <h1 className="t-h1">Catálogos de organización</h1>
                    <p className="text-ink-3">
                        Las áreas y el territorio con los que se clasifican
                        personas, solicitudes y presupuestos.
                    </p>
                </div>
                <nav
                    className="flex gap-1 border-b border-line"
                    aria-label="Catálogos"
                >
                    {TABS.map((t) => (
                        <Link
                            key={t.key}
                            href={t.href()}
                            aria-current={t.key === tab ? 'page' : undefined}
                            className="-mb-px inline-flex items-center gap-2 border-b-2 border-transparent px-3 py-2.5 text-ink-2 hover:text-ink aria-[current=page]:border-brand aria-[current=page]:font-medium aria-[current=page]:text-ink"
                        >
                            {t.label}
                            <span className="rounded-full bg-sunken px-1.5 text-xs text-ink-2 tabular-nums">
                                {counts[t.key]}
                            </span>
                        </Link>
                    ))}
                </nav>

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
                    <section className="overflow-hidden rounded-md border border-line bg-sheet">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3">
                            <p className="min-w-0 flex-1 text-[13px] text-ink-3">
                                {intro}
                            </p>
                            <label className="flex h-9 w-60 items-center gap-2 rounded-sm border border-line-strong bg-sheet px-2.5">
                                <Search
                                    className="size-4 text-ink-3"
                                    aria-hidden
                                />
                                <input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Nombre o código"
                                    aria-label={`Buscar en ${title.toLowerCase()}`}
                                    autoComplete="off"
                                    spellCheck={false}
                                    className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-ink-3"
                                />
                            </label>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[560px] text-sm">
                                <thead className="bg-sunken text-left">
                                    <tr className="t-overline">
                                        {columns.map((c, i) => (
                                            <th
                                                key={c.label}
                                                className={cn(
                                                    'py-2.5 font-medium',
                                                    i === 0 ? 'px-5' : 'px-3',
                                                    c.align === 'right' &&
                                                        'text-right',
                                                )}
                                            >
                                                {c.label}
                                            </th>
                                        ))}
                                        <th className="px-5 py-2.5 text-right font-medium">
                                            Acciones
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {shown.map((r) => (
                                        <tr
                                            key={r.id}
                                            className={cn(
                                                'hover:bg-paper',
                                                editing?.id === r.id &&
                                                    'bg-brand-soft/50',
                                            )}
                                        >
                                            {columns.map((c, i) => (
                                                <td
                                                    key={c.label}
                                                    className={cn(
                                                        'py-3',
                                                        i === 0
                                                            ? 'px-5 font-medium'
                                                            : 'px-3',
                                                        c.align === 'right' &&
                                                            'text-right tabular-nums',
                                                        c.className,
                                                    )}
                                                >
                                                    {c.cell(r)}
                                                </td>
                                            ))}
                                            <td className="px-5 py-3">
                                                <span className="flex justify-end gap-2">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            setEditing(r)
                                                        }
                                                    >
                                                        Editar
                                                    </Button>
                                                    <Button
                                                        variant="outline"
                                                        size="icon"
                                                        className="size-8 text-danger-ink"
                                                        disabled={!canDelete(r)}
                                                        aria-label={`Eliminar ${r.name}`}
                                                        title={
                                                            canDelete(r)
                                                                ? undefined
                                                                : lockNote
                                                        }
                                                        onClick={() =>
                                                            setToDelete(r)
                                                        }
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                    {shown.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={columns.length + 1}
                                                className="px-5 py-10 text-center text-ink-3"
                                            >
                                                Sin resultados.
                                            </td>
                                        </tr>
                                    ) : null}
                                </tbody>
                                <tfoot className="border-t-2 border-ink font-semibold">
                                    {footer(shown)}
                                </tfoot>
                            </table>
                        </div>
                        <p className="flex items-center gap-2 border-t border-line px-5 py-3 text-[13px] text-ink-3">
                            <Lock className="size-3.5 shrink-0" aria-hidden />
                            {lockNote}
                        </p>
                    </section>
                    <div
                        key={editing?.id ?? 'nuevo'}
                        className="lg:sticky lg:top-4"
                    >
                        {panel(editing, () => setEditing(null))}
                    </div>
                </div>
            </div>
            <ConfirmationDialog
                open={toDelete !== null}
                onOpenChange={(o) => !o && setToDelete(null)}
                title={`¿Eliminar ${toDelete?.name ?? ''}?`}
                description="Esta acción no se puede deshacer."
                confirmLabel="Eliminar"
                variant="destructive"
                processing={deleting}
                onConfirm={() => {
                    if (!toDelete) {
                        return;
                    }

                    setDeleting(true);
                    router.delete(deleteUrl(toDelete), {
                        preserveScroll: true,
                        onFinish: () => {
                            setDeleting(false);
                            setToDelete(null);
                        },
                    });
                }}
            />
        </AppLayout>
    );
}

/** Hoja del panel lateral con su pie de acciones. */
export function PanelForm({
    title,
    editing,
    onSubmit,
    onCancel,
    processing,
    submitLabel,
    children,
}: {
    title: string;
    editing: string | null;
    onSubmit: (e: FormEvent) => void;
    onCancel: () => void;
    processing: boolean;
    submitLabel: string;
    children: ReactNode;
}) {
    return (
        <form
            onSubmit={onSubmit}
            className="overflow-hidden rounded-md border border-line bg-sheet"
        >
            <div className="border-b border-line px-5 py-3">
                {editing ? <span className="t-overline">Editar</span> : null}
                <p className="font-semibold">{editing ?? title}</p>
            </div>
            <div className="flex flex-col gap-4 p-5">{children}</div>
            <div className="flex justify-end gap-2 border-t border-line bg-sunken px-5 py-3">
                {editing ? (
                    <Button type="button" variant="outline" onClick={onCancel}>
                        Cancelar
                    </Button>
                ) : null}
                <Button type="submit" disabled={processing}>
                    {submitLabel}
                </Button>
            </div>
        </form>
    );
}

export function Field({
    id,
    label,
    error,
    hint,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    hint?: string;
    children?: ReactNode;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint ? <p className="text-xs text-ink-3">{hint}</p> : null}
            <InputError message={error} />
        </div>
    );
}

export function CodeInput(props: React.ComponentProps<typeof Input>) {
    return (
        <Input
            autoComplete="off"
            spellCheck={false}
            className="font-mono uppercase"
            required
            {...props}
        />
    );
}
