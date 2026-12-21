import { Head, Link, router } from '@inertiajs/react';
import { Check, Lock, Plus, Search, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import ConfirmationDialog from '@/components/confirmation-dialog';
import { MODULE_LABELS, orderedModules } from '@/components/permission-matrix';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type RoleRow = {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    users_count: number;
    permissions_count: number;
    can_delete: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Roles', href: RoleController.index.url() },
];

export default function AdminRolesIndex({
    roles,
    filters,
    permissionsTotal,
    matrix,
}: {
    roles: RoleRow[];
    filters: { search: string };
    permissionsTotal: number;
    matrix: {
        modules: Record<string, number>;
        granted: Record<string, Record<string, number>>;
    };
}) {
    const [search, setSearch] = useState(filters.search);
    const [toDelete, setToDelete] = useState<RoleRow | null>(null);
    const [deleting, setDeleting] = useState(false);
    const first = useRef(true);
    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        const t = setTimeout(
            () =>
                router.get(
                    RoleController.index.url(),
                    search ? { search } : {},
                    {
                        preserveState: true,
                        preserveScroll: true,
                        replace: true,
                    },
                ),
            300,
        );

        return () => clearTimeout(t);
    }, [search]);

    const modules = orderedModules(Object.keys(matrix.modules));
    const cols = roles;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Roles" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <span className="t-overline">
                            Administración · Personas
                        </span>
                        <h1 className="t-h1">Roles</h1>
                        <p className="text-ink-3">
                            Cada rol es un paquete de permisos. Aquí ves qué
                            puede hacer cada uno y lo ajustas.
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={RoleController.create.url()}>
                            <Plus />
                            Nuevo rol
                        </Link>
                    </Button>
                </div>

                <section className="overflow-hidden rounded-md border border-line bg-sheet">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3">
                        <h2 className="font-semibold">Roles</h2>
                        <label className="flex h-9 w-64 items-center gap-2 rounded-sm border border-line-strong bg-sheet px-2.5">
                            <Search className="size-4 text-ink-3" aria-hidden />
                            <input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Nombre o identificador"
                                aria-label="Buscar rol"
                                autoComplete="off"
                                spellCheck={false}
                                className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-ink-3"
                            />
                        </label>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[820px] text-sm">
                            <thead className="bg-sunken text-left">
                                <tr className="t-overline">
                                    <th className="px-5 py-2.5 font-medium">
                                        Rol
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        Identificador
                                    </th>
                                    <th className="px-3 py-2.5 text-right font-medium">
                                        Usuarios
                                    </th>
                                    <th className="px-3 py-2.5 text-right font-medium">
                                        Permisos
                                    </th>
                                    <th className="px-5 py-2.5 text-right font-medium">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {roles.map((r) => (
                                    <tr key={r.id} className="hover:bg-paper">
                                        <td className="px-5 py-3">
                                            <span className="block font-medium">
                                                {r.name}
                                            </span>
                                            <span className="block text-[13px] text-ink-3">
                                                {r.description}
                                            </span>
                                        </td>
                                        <td className="px-3 py-3 font-mono text-[13px] text-ink-2">
                                            {r.slug}
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums">
                                            {r.users_count}
                                        </td>
                                        <td className="w-32 px-3 py-3">
                                            <span className="block text-right tabular-nums">
                                                {r.permissions_count}{' '}
                                                <span className="text-ink-3">
                                                    de {permissionsTotal}
                                                </span>
                                            </span>
                                            <span className="mt-1 block h-1 rounded-full bg-sunken">
                                                <span
                                                    className="block h-1 rounded-full bg-brand"
                                                    style={{
                                                        width: `${(r.permissions_count / Math.max(1, permissionsTotal)) * 100}%`,
                                                    }}
                                                />
                                            </span>
                                        </td>
                                        <td className="px-5 py-3">
                                            <span className="flex justify-end gap-2">
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <Link
                                                        href={RoleController.edit.url(
                                                            r.id,
                                                        )}
                                                    >
                                                        Editar
                                                    </Link>
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    size="icon"
                                                    className="size-8"
                                                    disabled={!r.can_delete}
                                                    aria-label={`Eliminar ${r.name}`}
                                                    title={
                                                        r.can_delete
                                                            ? undefined
                                                            : 'Tiene usuarios o lo usa una política'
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
                            </tbody>
                        </table>
                    </div>
                    <p className="flex items-center gap-2 border-t border-line px-5 py-3 text-[13px] text-ink-3">
                        <Lock className="size-3.5" aria-hidden />
                        Un rol solo se elimina si no tiene usuarios ni políticas
                        de aprobación que lo usen.
                    </p>
                </section>

                <section className="overflow-hidden rounded-md border border-line bg-sheet">
                    <div className="flex flex-wrap items-start justify-between gap-3 border-b border-line px-5 py-3">
                        <div>
                            <h2 className="font-semibold">
                                Qué puede hacer cada rol
                            </h2>
                            <p className="text-[13px] text-ink-3">
                                Permisos concedidos, de los que tiene cada
                                módulo.
                            </p>
                        </div>
                        <span className="flex items-center gap-1 text-[13px] text-ink-3">
                            <Check
                                className="size-3.5 text-done-ink"
                                aria-hidden
                            />
                            Módulo completo
                        </span>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[820px] text-sm">
                            <thead className="bg-sunken">
                                <tr className="t-overline">
                                    <th className="px-5 py-2.5 text-left font-medium">
                                        Módulo
                                    </th>
                                    {cols.map((r) => (
                                        <th
                                            key={r.id}
                                            className="px-3 py-2.5 text-right font-medium"
                                        >
                                            {r.name}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {modules.map((m) => {
                                    const total = matrix.modules[m];

                                    return (
                                        <tr key={m}>
                                            <td className="px-5 py-2.5">
                                                {MODULE_LABELS[m] ?? m}
                                            </td>
                                            {cols.map((r) => {
                                                const n =
                                                    matrix.granted[r.id]?.[m] ??
                                                    0;

                                                return (
                                                    <td
                                                        key={r.id}
                                                        className="px-3 py-2.5 text-right tabular-nums"
                                                    >
                                                        {n === 0 ? (
                                                            <span className="text-ink-3">
                                                                —
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex items-center gap-1">
                                                                {n === total ? (
                                                                    <Check
                                                                        className="size-3.5 text-done-ink"
                                                                        aria-label="Módulo completo"
                                                                    />
                                                                ) : null}
                                                                <span className="font-medium">
                                                                    {n}
                                                                </span>
                                                                <span className="text-ink-3">
                                                                    /{total}
                                                                </span>
                                                            </span>
                                                        )}
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    );
                                })}
                            </tbody>
                            <tfoot className="border-t-2 border-ink font-semibold">
                                <tr>
                                    <td className="px-5 py-2.5">
                                        Total · de {permissionsTotal}
                                    </td>
                                    {cols.map((r) => (
                                        <td
                                            key={r.id}
                                            className="px-3 py-2.5 text-right tabular-nums"
                                        >
                                            {r.permissions_count}
                                        </td>
                                    ))}
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </section>
            </div>
            <ConfirmationDialog
                open={toDelete !== null}
                onOpenChange={(o) => !o && setToDelete(null)}
                title={`¿Eliminar el rol ${toDelete?.name ?? ''}?`}
                description="Nadie lo tiene asignado. Esta acción no se puede deshacer."
                confirmLabel="Eliminar rol"
                variant="destructive"
                processing={deleting}
                onConfirm={() => {
                    if (!toDelete) {
                        return;
                    }

                    setDeleting(true);
                    router.delete(RoleController.destroy.url(toDelete.id), {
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
