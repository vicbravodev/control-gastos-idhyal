import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ApprovalPolicyController from '@/actions/App/Http/Controllers/ApprovalPolicies/ApprovalPolicyController';
import { ActivePill } from '@/components/active-pill';
import {
    ChainDiagram,
    chainStepsLabel,
} from '@/components/approval-policies/chain-diagram';
import type { ChainGroup } from '@/components/approval-policies/chain-diagram';
import ConfirmationDialog from '@/components/confirmation-dialog';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import type { BreadcrumbItem } from '@/types';

type PolicyRow = {
    id: number;
    document_type_label: string;
    name: string;
    version: number;
    applies_to_label: string | null;
    chain_summary: string;
    chain: ChainGroup[];
    effective_from: string | null;
    effective_to: string | null;
    is_active: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Políticas de aprobación',
        href: ApprovalPolicyController.index.url(),
    },
];

function vigencia(from: string | null, to: string | null): string {
    if (!from && !to) {
        return 'Sin límite';
    }

    if (!to) {
        return `Desde el ${formatDate(from)}`;
    }

    if (!from) {
        return `Hasta el ${formatDate(to)}`;
    }

    return `${formatDate(from)} – ${formatDate(to)}`;
}

export default function ApprovalPoliciesIndex({
    policies,
    canDelete,
}: {
    policies: PolicyRow[];
    canDelete: boolean;
}) {
    const [search, setSearch] = useState('');
    const [toDelete, setToDelete] = useState<PolicyRow | null>(null);
    const [deleting, setDeleting] = useState(false);
    const q = search.trim().toLocaleLowerCase('es');
    const shown = policies.filter(
        (p) => !q || p.name.toLocaleLowerCase('es').includes(q),
    );
    const active = policies.filter((p) => p.is_active).length;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Políticas de aprobación" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <span className="t-overline">
                            Administración · Reglas
                        </span>
                        <h1 className="t-h1">Políticas de aprobación</h1>
                        <p className="text-ink-3">
                            Quién firma cada solicitud de gasto y en qué orden.
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={ApprovalPolicyController.create.url()}>
                            <Plus />
                            Nueva política
                        </Link>
                    </Button>
                </div>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <label className="flex h-9 w-80 max-w-full items-center gap-2 rounded-sm border border-line-strong bg-sheet px-2.5">
                        <Search className="size-4 text-ink-3" aria-hidden />
                        <input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Buscar por nombre"
                            aria-label="Buscar política"
                            autoComplete="off"
                            className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-ink-3"
                        />
                    </label>
                    <span className="text-[13px] text-ink-3 tabular-nums">
                        {policies.length}{' '}
                        {policies.length === 1 ? 'política' : 'políticas'} ·{' '}
                        {active} {active === 1 ? 'activa' : 'activas'}
                    </span>
                </div>

                {shown.map((p) => (
                    <section
                        key={p.id}
                        className="overflow-hidden rounded-md border border-line bg-sheet"
                    >
                        <div className="flex flex-wrap items-center gap-3 border-b border-line px-5 py-3">
                            <span className="t-folio text-ink-2">
                                POL-{p.id}
                            </span>
                            <h2 className="font-semibold">{p.name}</h2>
                            <ActivePill
                                active={p.is_active}
                                labels={['Activa', 'Inactiva']}
                            />
                            <span className="text-[13px] text-ink-3">
                                Versión {p.version}
                            </span>
                            <span className="ms-auto flex gap-2">
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={ApprovalPolicyController.edit.url(
                                            p.id,
                                        )}
                                    >
                                        <Pencil />
                                        Editar
                                    </Link>
                                </Button>
                                {canDelete ? (
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        className="size-8 text-danger-ink"
                                        aria-label={`Eliminar ${p.name}`}
                                        onClick={() => setToDelete(p)}
                                    >
                                        <Trash2 />
                                    </Button>
                                ) : null}
                            </span>
                        </div>
                        <div className="flex flex-col gap-3 overflow-x-auto px-5 py-4">
                            {p.chain.length > 0 ? (
                                <ChainDiagram chain={p.chain} />
                            ) : (
                                <p className="text-ink-3">Sin pasos.</p>
                            )}
                            <p className="text-[13px] text-ink-3">
                                {p.chain_summary}
                            </p>
                        </div>
                        <dl className="grid border-t border-line bg-sunken text-sm sm:grid-cols-[auto_auto_1fr]">
                            {[
                                [
                                    'Aplica a',
                                    p.applies_to_label ??
                                        'Todas las solicitudes (por defecto)',
                                ],
                                [
                                    'Vigencia',
                                    vigencia(p.effective_from, p.effective_to),
                                ],
                                ['Pasos', chainStepsLabel(p.chain)],
                            ].map(([k, v]) => (
                                <div
                                    key={k}
                                    className="border-line px-5 py-2.5 sm:border-e sm:last:border-e-0"
                                >
                                    <dt className="t-overline">{k}</dt>
                                    <dd>{v}</dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                ))}
                {shown.length === 0 ? (
                    <p className="rounded-md border border-line bg-sheet px-5 py-10 text-center text-ink-3">
                        {policies.length === 0
                            ? 'Aún no hay políticas.'
                            : 'Ninguna política con ese nombre.'}
                    </p>
                ) : null}
            </div>
            <ConfirmationDialog
                open={toDelete !== null}
                onOpenChange={(o) => !o && setToDelete(null)}
                title={`¿Eliminar la política ${toDelete?.name ?? ''}?`}
                description="Las solicitudes que ya la usaron conservan su cadena. Esta acción no se puede deshacer."
                confirmLabel="Eliminar política"
                variant="destructive"
                processing={deleting}
                onConfirm={() => {
                    if (!toDelete) {
                        return;
                    }

                    setDeleting(true);
                    router.delete(
                        ApprovalPolicyController.destroy.url(toDelete.id),
                        {
                            preserveScroll: true,
                            onFinish: () => {
                                setDeleting(false);
                                setToDelete(null);
                            },
                        },
                    );
                }}
            />
        </AppLayout>
    );
}
