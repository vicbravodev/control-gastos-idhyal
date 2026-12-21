import { Head, router, useForm } from '@inertiajs/react';
import { Lock, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import ExpenseConceptController from '@/actions/App/Http/Controllers/ExpenseConcepts/ExpenseConceptController';
import { ActivePill } from '@/components/active-pill';
import ConfirmationDialog from '@/components/confirmation-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type ConceptRow = {
    id: number;
    name: string;
    is_active: boolean;
    sort_order: number;
    expense_requests_count: number;
    evidence_profile: string;
    evidence_profile_label: string;
};

type EvidenceProfileOption = {
    value: string;
    label: string;
    description: string;
};

type Filter = 'all' | 'active' | 'inactive';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Conceptos de gasto', href: ExpenseConceptController.index.url() },
];

/** Alta o edición en el panel lateral: con `concept` edita, sin él da de alta. */
function ConceptPanel({
    concept,
    nextSortOrder,
    evidenceProfiles,
    onDone,
}: {
    concept: ConceptRow | null;
    nextSortOrder: number;
    evidenceProfiles: EvidenceProfileOption[];
    onDone: () => void;
}) {
    const { data, setData, post, put, processing, errors, reset } = useForm({
        name: concept?.name ?? '',
        sort_order: concept?.sort_order ?? nextSortOrder,
        is_active: concept?.is_active ?? true,
        evidence_profile: concept?.evidence_profile ?? 'ninguno',
    });
    const profile = evidenceProfiles.find(
        (p) => p.value === data.evidence_profile,
    );

    function submit(e: FormEvent) {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onDone();
            },
        };

        if (concept) {
            put(ExpenseConceptController.update.url(concept.id), options);
        } else {
            post(ExpenseConceptController.store.url(), options);
        }
    }

    return (
        <form
            onSubmit={submit}
            className="overflow-hidden rounded-md border border-line bg-sheet lg:sticky lg:top-4"
        >
            <div className="border-b border-line px-5 py-3">
                {concept ? (
                    <span className="t-overline">Editar concepto</span>
                ) : null}
                <p className="font-semibold">
                    {concept ? concept.name : 'Nuevo concepto'}
                </p>
            </div>
            <div className="flex flex-col gap-4 p-5">
                <div className="grid gap-2">
                    <Label htmlFor="name">Nombre</Label>
                    <Input
                        id="name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder="Mantenimiento de vehículos"
                        autoComplete="off"
                        required
                    />
                    <p className="text-xs text-ink-3">
                        Así lo verá quien haga la solicitud.
                    </p>
                    <InputError message={errors.name} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="sort_order">Orden</Label>
                    <Input
                        id="sort_order"
                        type="number"
                        min={0}
                        className="w-32 tabular-nums"
                        value={data.sort_order}
                        onChange={(e) =>
                            setData('sort_order', Number(e.target.value))
                        }
                    />
                    <p className="text-xs text-ink-3">
                        Posición en la lista; el menor va primero.
                    </p>
                    <InputError message={errors.sort_order} />
                </div>
                {evidenceProfiles.length > 0 ? (
                    <div className="grid gap-2">
                        <Label htmlFor="evidence_profile">
                            Evidencia que se pide
                        </Label>
                        <Select
                            value={data.evidence_profile}
                            onValueChange={(v) =>
                                setData('evidence_profile', v)
                            }
                        >
                            <SelectTrigger id="evidence_profile">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {evidenceProfiles.map((p) => (
                                    <SelectItem key={p.value} value={p.value}>
                                        {p.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <p className="text-xs text-ink-3">
                            {profile?.description ??
                                'Qué tiene que subir quien compruebe este gasto, además de la factura.'}
                        </p>
                        <InputError message={errors.evidence_profile} />
                    </div>
                ) : null}
                <label className="flex items-start gap-2.5">
                    <Checkbox
                        className="mt-0.5"
                        checked={data.is_active}
                        onCheckedChange={(v) =>
                            setData('is_active', v === true)
                        }
                    />
                    <span>
                        <span className="block text-sm">Activo</span>
                        <span className="block text-xs text-ink-3">
                            Se ofrece en solicitudes nuevas.
                        </span>
                    </span>
                </label>
            </div>
            <div className="flex justify-end gap-2 border-t border-line bg-sunken px-5 py-3">
                {concept ? (
                    <Button type="button" variant="outline" onClick={onDone}>
                        Cancelar
                    </Button>
                ) : null}
                <Button type="submit" disabled={processing}>
                    Guardar concepto
                </Button>
            </div>
        </form>
    );
}

export default function ExpenseConceptsIndex({
    concepts,
    nextSortOrder,
    evidenceProfiles = [],
}: {
    concepts: ConceptRow[];
    nextSortOrder: number;
    evidenceProfiles?: EvidenceProfileOption[];
}) {
    const showsEvidence = evidenceProfiles.length > 0;
    const [filter, setFilter] = useState<Filter>('all');
    const [search, setSearch] = useState('');
    const [editing, setEditing] = useState<ConceptRow | null>(null);
    const [toDelete, setToDelete] = useState<ConceptRow | null>(null);
    const [deleting, setDeleting] = useState(false);

    const counts = {
        all: concepts.length,
        active: concepts.filter((c) => c.is_active).length,
        inactive: concepts.filter((c) => !c.is_active).length,
    };
    const q = search.trim().toLocaleLowerCase('es');
    const rows = concepts.filter(
        (c) =>
            (filter === 'all' || c.is_active === (filter === 'active')) &&
            (!q || c.name.toLocaleLowerCase('es').includes(q)),
    );
    const requests = rows.reduce((s, c) => s + c.expense_requests_count, 0);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Conceptos de gasto" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">Administración · Reglas</span>
                    <h1 className="t-h1">Conceptos de gasto</h1>
                    <p className="text-ink-3">
                        La lista de la que elige quien pide dinero. Desactiva un
                        concepto para retirarlo sin perder su historial.
                    </p>
                </div>

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
                    <section className="overflow-hidden rounded-md border border-line bg-sheet">
                        <div className="flex flex-wrap items-center gap-2 border-b border-line px-5 py-4">
                            {(
                                [
                                    ['all', 'Todos'],
                                    ['active', 'Activos'],
                                    ['inactive', 'Inactivos'],
                                ] as const
                            ).map(([v, label]) => (
                                <button
                                    key={v}
                                    type="button"
                                    aria-pressed={filter === v}
                                    onClick={() => setFilter(v)}
                                    className="group inline-flex h-8 items-center gap-1.5 rounded-sm border border-line-strong bg-sheet px-2.5 text-sm aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-sheet"
                                >
                                    {label}
                                    <span className="text-ink-3 tabular-nums group-aria-pressed:text-sheet/70">
                                        {counts[v]}
                                    </span>
                                </button>
                            ))}
                            <label className="ms-auto flex h-9 w-60 items-center gap-2 rounded-sm border border-line-strong bg-sheet px-2.5">
                                <Search
                                    className="size-4 text-ink-3"
                                    aria-hidden
                                />
                                <input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Nombre del concepto"
                                    aria-label="Buscar concepto"
                                    autoComplete="off"
                                    className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-ink-3"
                                />
                            </label>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[600px] text-sm">
                                <thead className="bg-sunken text-left">
                                    <tr className="t-overline">
                                        <th className="px-5 py-2.5 font-medium">
                                            Concepto
                                        </th>
                                        <th className="px-3 py-2.5 text-right font-medium">
                                            Orden
                                        </th>
                                        {showsEvidence ? (
                                            <th className="px-3 py-2.5 font-medium">
                                                Evidencia
                                            </th>
                                        ) : null}
                                        <th className="px-3 py-2.5 font-medium">
                                            Estado
                                        </th>
                                        <th className="px-3 py-2.5 text-right font-medium">
                                            Solicitudes
                                        </th>
                                        <th className="px-5 py-2.5 text-right font-medium">
                                            Acciones
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {rows.map((c) => (
                                        <tr
                                            key={c.id}
                                            className={cn(
                                                'hover:bg-paper',
                                                editing?.id === c.id &&
                                                    'bg-brand-soft/50',
                                            )}
                                        >
                                            <td className="px-5 py-3 font-medium">
                                                {c.name}
                                            </td>
                                            <td className="px-3 py-3 text-right text-ink-2 tabular-nums">
                                                {c.sort_order}
                                            </td>
                                            {showsEvidence ? (
                                                <td className="px-3 py-3 text-ink-2">
                                                    {c.evidence_profile ===
                                                    'ninguno'
                                                        ? '—'
                                                        : c.evidence_profile_label}
                                                </td>
                                            ) : null}
                                            <td className="px-3 py-3">
                                                <ActivePill
                                                    active={c.is_active}
                                                />
                                            </td>
                                            <td className="px-3 py-3 text-right tabular-nums">
                                                {c.expense_requests_count}
                                            </td>
                                            <td className="px-5 py-3">
                                                <span className="flex justify-end gap-2">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            setEditing(c)
                                                        }
                                                    >
                                                        Editar
                                                    </Button>
                                                    <Button
                                                        variant="outline"
                                                        size="icon"
                                                        className="size-8 text-danger-ink"
                                                        disabled={
                                                            c.expense_requests_count >
                                                            0
                                                        }
                                                        aria-label={`Eliminar ${c.name}`}
                                                        title={
                                                            c.expense_requests_count >
                                                            0
                                                                ? 'Tiene solicitudes: desactívalo en su lugar'
                                                                : undefined
                                                        }
                                                        onClick={() =>
                                                            setToDelete(c)
                                                        }
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                    {rows.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={showsEvidence ? 6 : 5}
                                                className="px-5 py-10 text-center text-ink-3"
                                            >
                                                No hay conceptos con estos
                                                filtros.
                                            </td>
                                        </tr>
                                    ) : null}
                                </tbody>
                                <tfoot className="border-t-2 border-ink font-semibold">
                                    <tr>
                                        <td
                                            className="px-5 py-2.5"
                                            colSpan={showsEvidence ? 4 : 3}
                                        >
                                            {rows.length}{' '}
                                            {rows.length === 1
                                                ? 'concepto'
                                                : 'conceptos'}
                                        </td>
                                        <td className="px-3 py-2.5 text-right tabular-nums">
                                            {requests}
                                        </td>
                                        <td />
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        <p className="flex items-center gap-2 border-t border-line px-5 py-3 text-[13px] text-ink-3">
                            <Lock className="size-3.5" aria-hidden />
                            Un concepto con solicitudes no se puede eliminar;
                            desactívalo.
                        </p>
                    </section>

                    <ConceptPanel
                        key={editing?.id ?? `nuevo-${nextSortOrder}`}
                        concept={editing}
                        nextSortOrder={nextSortOrder}
                        evidenceProfiles={evidenceProfiles}
                        onDone={() => setEditing(null)}
                    />
                </div>
            </div>
            <ConfirmationDialog
                open={toDelete !== null}
                onOpenChange={(o) => !o && setToDelete(null)}
                title={`¿Eliminar ${toDelete?.name ?? ''}?`}
                description="No tiene solicitudes. Esta acción no se puede deshacer."
                confirmLabel="Eliminar"
                variant="destructive"
                processing={deleting}
                onConfirm={() => {
                    if (!toDelete) {
                        return;
                    }

                    setDeleting(true);
                    router.delete(
                        ExpenseConceptController.destroy.url(toDelete.id),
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
