import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { Pencil, Plus, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import StaffUserController from '@/actions/App/Http/Controllers/Admin/StaffUserController';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import type { BreadcrumbItem } from '@/types';

type UserRow = {
    id: number;
    name: string;
    email: string;
    role: { id: number; slug: string; name: string } | null;
    region: { id: number; name: string; code: string | null } | null;
    state: { id: number; name: string; code: string | null } | null;
    department: { id: number; name: string; code: string | null } | null;
    deactivated_at: string | null;
};

type Filters = {
    search: string;
    role: string;
    department: string;
    status: 'active' | 'deactivated';
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Usuarios', href: StaffUserController.index.url() },
];

const ALL = '__all';

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join('');
}

export default function AdminUsersIndex({
    users,
    filters,
    roles,
    departments,
    roleCounts,
    statusCounts,
}: {
    users: UserRow[];
    filters: Filters;
    roles: { value: string; label: string }[];
    departments: { value: string; label: string }[];
    roleCounts: Record<string, number>;
    statusCounts: { active: number; deactivated: number };
}) {
    const cuentasUrl = usePage().props.cuentas?.url;
    const apply = (next: Partial<Filters>) => {
        const q = { ...filters, ...next };
        router.get(
            StaffUserController.index.url(),
            Object.fromEntries(
                Object.entries(q).filter(
                    ([k, v]) => v && !(k === 'status' && v === 'active'),
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const [search, setSearch] = useState(filters.search);
    const first = useRef(true);
    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        const t = setTimeout(() => apply({ search }), 300);

        return () => clearTimeout(t);
    }, [search]); // eslint-disable-line react-hooks/exhaustive-deps

    const viewTotal =
        filters.status === 'deactivated'
            ? statusCounts.deactivated
            : statusCounts.active;
    const chip = (
        key: string,
        label: string,
        n: number,
        pressed: boolean,
        onClick: () => void,
    ) => (
        <button
            key={key}
            type="button"
            aria-pressed={pressed}
            onClick={onClick}
            className="group inline-flex h-8 items-center gap-1.5 rounded-sm border border-line-strong bg-sheet px-2.5 text-sm aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-sheet"
        >
            {label}
            <span className="text-ink-3 tabular-nums group-aria-pressed:text-sheet/70">
                {n}
            </span>
        </button>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Usuarios" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <span className="t-overline">
                            Administración · Personas
                        </span>
                        <h1 className="t-h1">Usuarios</h1>
                        <p className="text-ink-3">
                            Quién entra al sistema, con qué rol y en qué región
                            y estado trabaja.
                        </p>
                    </div>
                    {cuentasUrl ? (
                        // Con cuentas, las altas y bajas se hacen allá; aquí llegan sin rol.
                        <Button asChild>
                            <a href={`${cuentasUrl}usuarios`}>
                                Administrar accesos
                            </a>
                        </Button>
                    ) : (
                        <Button asChild>
                            <Link href={StaffUserController.create.url()}>
                                <Plus />
                                Nuevo usuario
                            </Link>
                        </Button>
                    )}
                </div>

                <section className="overflow-hidden rounded-md border border-line bg-sheet">
                    <div className="flex flex-col gap-3 border-b border-line px-5 py-4">
                        <div className="flex flex-wrap gap-2">
                            {chip(
                                'all',
                                'Todos',
                                viewTotal,
                                !filters.role,
                                () => apply({ role: '' }),
                            )}
                            {roles
                                .filter((r) => roleCounts[r.value])
                                .map((r) =>
                                    chip(
                                        r.value,
                                        r.label,
                                        roleCounts[r.value] ?? 0,
                                        filters.role === r.value,
                                        () =>
                                            apply({
                                                role:
                                                    filters.role === r.value
                                                        ? ''
                                                        : r.value,
                                            }),
                                    ),
                                )}
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Select
                                value={filters.department || ALL}
                                onValueChange={(v) =>
                                    apply({ department: v === ALL ? '' : v })
                                }
                            >
                                <SelectTrigger
                                    className="w-56"
                                    aria-label="Departamento"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ALL}>
                                        Todos los departamentos
                                    </SelectItem>
                                    {departments.map((d) => (
                                        <SelectItem
                                            key={d.value}
                                            value={d.value}
                                        >
                                            {d.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <label className="flex h-9 w-64 items-center gap-2 rounded-sm border border-line-strong bg-sheet px-2.5">
                                <Search
                                    className="size-4 text-ink-3"
                                    aria-hidden
                                />
                                <input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Nombre o correo"
                                    aria-label="Buscar por nombre o correo"
                                    autoComplete="off"
                                    spellCheck={false}
                                    className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-ink-3"
                                />
                            </label>
                            <div
                                role="group"
                                aria-label="Activos o de baja"
                                className="ms-auto inline-flex rounded-md border border-line bg-sunken p-0.5 text-sm"
                            >
                                {(
                                    [
                                        [
                                            'active',
                                            'Activos',
                                            statusCounts.active,
                                        ],
                                        [
                                            'deactivated',
                                            'De baja',
                                            statusCounts.deactivated,
                                        ],
                                    ] as const
                                ).map(([v, label, n]) => (
                                    <button
                                        key={v}
                                        type="button"
                                        aria-pressed={filters.status === v}
                                        onClick={() =>
                                            apply({ status: v, role: '' })
                                        }
                                        className="h-7 rounded-[5px] px-2.5 text-ink-2 aria-pressed:bg-sheet aria-pressed:text-ink aria-pressed:shadow-sm"
                                    >
                                        {label}{' '}
                                        <span className="text-ink-3 tabular-nums">
                                            {n}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>

                    {users.length === 0 ? (
                        <div className="px-6 py-16 text-center">
                            <h3 className="t-h3">Sin resultados</h3>
                            <p className="text-ink-3">
                                {filters.status === 'deactivated'
                                    ? 'Nadie está dado de baja.'
                                    : 'No hay usuarios con estos filtros.'}
                            </p>
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[860px] text-sm">
                                <thead className="bg-sunken text-left">
                                    <tr className="t-overline">
                                        <th className="px-5 py-2.5 font-medium">
                                            Usuario
                                        </th>
                                        <th className="px-3 py-2.5 font-medium">
                                            Rol
                                        </th>
                                        <th className="px-3 py-2.5 font-medium">
                                            Departamento
                                        </th>
                                        <th className="px-3 py-2.5 font-medium">
                                            Región
                                        </th>
                                        <th className="px-3 py-2.5 font-medium">
                                            Estado
                                        </th>
                                        <th className="px-5 py-2.5 text-right font-medium">
                                            Acciones
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {users.map((u) => (
                                        <tr
                                            key={u.id}
                                            className="hover:bg-paper"
                                        >
                                            <td className="px-5 py-3">
                                                <div className="flex items-center gap-3">
                                                    <span className="grid size-8 shrink-0 place-items-center rounded-full bg-brand-soft text-xs font-semibold text-brand-text">
                                                        {initials(u.name)}
                                                    </span>
                                                    <span className="min-w-0">
                                                        <span className="block font-medium">
                                                            {u.name}
                                                        </span>
                                                        <span className="block text-[13px] text-ink-3">
                                                            {u.deactivated_at
                                                                ? `Dado de baja el ${formatDate(u.deactivated_at)} · ${u.email}`
                                                                : u.email}
                                                        </span>
                                                    </span>
                                                </div>
                                            </td>
                                            <td className="px-3 py-3">
                                                {u.role?.name ?? '—'}
                                            </td>
                                            <td className="px-3 py-3 text-ink-2">
                                                {u.department?.name ?? '—'}
                                            </td>
                                            <td className="px-3 py-3 text-ink-2">
                                                {u.region?.name ?? '—'}
                                            </td>
                                            <td className="px-3 py-3 text-ink-2">
                                                {u.state?.name ?? '—'}
                                            </td>
                                            <td className="px-5 py-3">
                                                <div className="flex justify-end gap-2">
                                                    {u.deactivated_at &&
                                                    !cuentasUrl ? (
                                                        <Form
                                                            {...StaffUserController.reactivate.form(
                                                                u.id,
                                                            )}
                                                            options={{
                                                                preserveScroll: true,
                                                            }}
                                                        >
                                                            {({
                                                                processing,
                                                            }) => (
                                                                <Button
                                                                    type="submit"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    disabled={
                                                                        processing
                                                                    }
                                                                >
                                                                    Reactivar
                                                                </Button>
                                                            )}
                                                        </Form>
                                                    ) : null}
                                                    <Button
                                                        variant="outline"
                                                        size="icon"
                                                        className="size-8"
                                                        asChild
                                                    >
                                                        <Link
                                                            href={StaffUserController.edit.url(
                                                                u.id,
                                                            )}
                                                            aria-label={`Editar a ${u.name}`}
                                                        >
                                                            <Pencil />
                                                        </Link>
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-[13px] text-ink-3">
                        <span>
                            {users.length}{' '}
                            {users.length === 1 ? 'usuario' : 'usuarios'}
                        </span>
                        <span>
                            Los permisos de cada rol se definen en{' '}
                            <Link
                                href={RoleController.index.url()}
                                className="text-brand-text hover:underline"
                            >
                                Roles
                            </Link>
                            .
                        </span>
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
