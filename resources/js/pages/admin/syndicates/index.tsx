import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import SyndicateController from '@/actions/App/Http/Controllers/Admin/SyndicateController';
import { ActivePill } from '@/components/active-pill';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { Field, PanelForm } from '@/pages/admin/_catalog';

type SyndicateRow = {
    id: number;
    name: string;
    short_name: string | null;
    address: string | null;
    registration: string | null;
    city: string | null;
    is_active: boolean;
    logo_url: string | null;
    users_count: number;
    companies_count: number;
    receipts_count: number;
};

function SyndicatePanel({
    syndicate,
    done,
}: {
    syndicate: SyndicateRow | null;
    done: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm<{
        name: string;
        short_name: string;
        address: string;
        registration: string;
        city: string;
        is_active: boolean;
        logo: File | null;
        _method?: string;
    }>({
        name: syndicate?.name ?? '',
        short_name: syndicate?.short_name ?? '',
        address: syndicate?.address ?? '',
        registration: syndicate?.registration ?? '',
        city: syndicate?.city ?? '',
        is_active: syndicate?.is_active ?? true,
        logo: null,
        // Con archivo, la edición viaja como POST con _method.
        ...(syndicate ? { _method: 'put' } : {}),
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        const url = syndicate
            ? SyndicateController.update.url(syndicate.id)
            : SyndicateController.store.url();
        post(url, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: done,
        });
    }

    return (
        <PanelForm
            title="Nuevo sindicato"
            editing={syndicate?.name ?? null}
            onSubmit={submit}
            onCancel={done}
            processing={processing}
            submitLabel="Guardar sindicato"
        >
            <Field id="name" label="Nombre" error={errors.name}>
                <Input
                    id="name"
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                    required
                />
            </Field>
            <Field
                id="short_name"
                label="Siglas"
                error={errors.short_name}
                hint="Así aparece en listas y en el nombre del PDF."
            >
                <Input
                    id="short_name"
                    value={data.short_name}
                    onChange={(e) => setData('short_name', e.target.value)}
                />
            </Field>
            <Field id="address" label="Domicilio" error={errors.address}>
                <Textarea
                    id="address"
                    rows={3}
                    value={data.address}
                    onChange={(e) => setData('address', e.target.value)}
                />
            </Field>
            <Field
                id="registration"
                label="Registro federal"
                error={errors.registration}
            >
                <Input
                    id="registration"
                    value={data.registration}
                    onChange={(e) => setData('registration', e.target.value)}
                />
            </Field>
            <Field
                id="city"
                label="Ciudad"
                error={errors.city}
                hint="Va antes de la fecha: «Ciudad de México, a 1 de marzo»."
            >
                <Input
                    id="city"
                    value={data.city}
                    onChange={(e) => setData('city', e.target.value)}
                />
            </Field>
            <Field
                id="logo"
                label="Logo"
                error={errors.logo}
                hint="PNG o JPG, hasta 2 MB. Sale en el recibo junto al de la empresa."
            >
                {syndicate?.logo_url ? (
                    <img
                        src={syndicate.logo_url}
                        alt=""
                        className="h-14 w-fit object-contain"
                    />
                ) : null}
                <Input
                    id="logo"
                    type="file"
                    accept="image/png,image/jpeg"
                    onChange={(e) =>
                        setData('logo', e.target.files?.[0] ?? null)
                    }
                />
            </Field>
            <label className="flex items-start gap-2.5">
                <Checkbox
                    className="mt-0.5"
                    checked={data.is_active}
                    onCheckedChange={(v) => setData('is_active', v === true)}
                />
                <span>
                    <span className="block text-sm">Activo</span>
                    <span className="block text-xs text-ink-3">
                        Inactivo ya no se ofrece para recibos ni solicitudes.
                    </span>
                </span>
            </label>
        </PanelForm>
    );
}

type Branch = { id: number; name: string; syndicate_id: number | null };

/** Ramas de informes («Alimentos FESIL»): con qué sindicato de aquí emite cada una. */
function Branches({
    branches,
    error,
    syndicates,
}: {
    branches: Branch[];
    error: string | null;
    syndicates: SyndicateRow[];
}) {
    const unassigned = branches.filter((b) => b.syndicate_id === null).length;

    function pair(branch: Branch, value: string) {
        router.put(
            SyndicateController.pairBranch.url(branch.id),
            {
                name: branch.name,
                syndicate_id: value === 'none' ? null : Number(value),
            },
            { preserveScroll: true },
        );
    }

    return (
        <section className="flex flex-col gap-3">
            <div className="flex flex-col gap-1">
                <h2 className="t-h2">Sindicatos de Informes</h2>
                <p className="text-ink-3">
                    En Informes cada empresa trae su sindicato. Elige aquí con
                    cuál de los de arriba se emite su recibo. Las empresas de
                    uno sin asignar no salen al hacer recibos.
                    {unassigned > 0 ? ` Hay ${unassigned} sin asignar.` : null}
                </p>
            </div>
            {error ? (
                <p className="rounded-md border border-line bg-sheet p-4 text-sm text-danger-ink">
                    {error}
                </p>
            ) : (
                <div className="overflow-x-auto rounded-md border border-line bg-sheet">
                    <table className="w-full min-w-[480px] text-sm">
                        <thead className="bg-sunken text-left">
                            <tr className="t-overline">
                                <th className="px-5 py-2.5 font-medium">
                                    En Informes
                                </th>
                                <th className="px-5 py-2.5 font-medium">
                                    Se emite como
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {branches.map((b) => (
                                <tr key={b.id}>
                                    <td className="px-5 py-2.5 font-medium">
                                        {b.name}
                                    </td>
                                    <td className="px-5 py-2.5">
                                        <Select
                                            value={
                                                b.syndicate_id === null
                                                    ? 'none'
                                                    : String(b.syndicate_id)
                                            }
                                            onValueChange={(v) => pair(b, v)}
                                        >
                                            <SelectTrigger
                                                aria-label={`Sindicato con el que se emite ${b.name}`}
                                                className={cn(
                                                    'w-64',
                                                    b.syndicate_id === null &&
                                                        'text-ink-3',
                                                )}
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="none">
                                                    Sin asignar
                                                </SelectItem>
                                                {syndicates
                                                    .filter(
                                                        (s) =>
                                                            s.is_active ||
                                                            s.id ===
                                                                b.syndicate_id,
                                                    )
                                                    .map((s) => (
                                                        <SelectItem
                                                            key={s.id}
                                                            value={String(s.id)}
                                                        >
                                                            {s.short_name ??
                                                                s.name}
                                                        </SelectItem>
                                                    ))}
                                            </SelectContent>
                                        </Select>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}

export default function AdminSyndicatesIndex({
    syndicates,
    branches,
    branchesError = null,
}: {
    syndicates: SyndicateRow[];
    branches?: Branch[];
    branchesError?: string | null;
}) {
    const [editing, setEditing] = useState<SyndicateRow | null>(null);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Sindicatos', href: SyndicateController.index.url() },
            ]}
        >
            <Head title="Sindicatos" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">
                        Administración · Sindicatos
                    </span>
                    <h1 className="t-h1">Sindicatos</h1>
                    <p className="text-ink-3">
                        Sus datos y su logo salen en cada recibo. A quién se le
                        asigna cada uno se elige en Usuarios.
                    </p>
                </div>
                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
                    <section className="overflow-x-auto rounded-md border border-line bg-sheet">
                        <table className="w-full min-w-[560px] text-sm">
                            <thead className="bg-sunken text-left">
                                <tr className="t-overline">
                                    <th className="px-5 py-2.5 font-medium">
                                        Sindicato
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        Estado
                                    </th>
                                    <th className="px-3 py-2.5 text-right font-medium">
                                        Personas
                                    </th>
                                    <th className="px-3 py-2.5 text-right font-medium">
                                        Empresas
                                    </th>
                                    <th className="px-3 py-2.5 text-right font-medium">
                                        Recibos
                                    </th>
                                    <th className="px-5 py-2.5" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {syndicates.map((s) => (
                                    <tr
                                        key={s.id}
                                        className={cn(
                                            'hover:bg-paper',
                                            editing?.id === s.id &&
                                                'bg-brand-soft/50',
                                        )}
                                    >
                                        <td className="px-5 py-3">
                                            <span className="flex items-center gap-3">
                                                {s.logo_url ? (
                                                    <img
                                                        src={s.logo_url}
                                                        alt=""
                                                        className="size-8 object-contain"
                                                    />
                                                ) : null}
                                                <span>
                                                    <span className="block font-medium">
                                                        {s.short_name ?? s.name}
                                                    </span>
                                                    {s.short_name ? (
                                                        <span className="block text-xs text-ink-3">
                                                            {s.name}
                                                        </span>
                                                    ) : null}
                                                </span>
                                            </span>
                                        </td>
                                        <td className="px-3 py-3">
                                            <ActivePill active={s.is_active} />
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums">
                                            {s.users_count}
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums">
                                            {s.companies_count}
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums">
                                            {s.receipts_count}
                                        </td>
                                        <td className="px-5 py-3 text-right">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() => setEditing(s)}
                                            >
                                                Editar
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </section>
                    <div
                        key={editing?.id ?? 'nuevo'}
                        className="lg:sticky lg:top-4"
                    >
                        <SyndicatePanel
                            syndicate={editing}
                            done={() => setEditing(null)}
                        />
                    </div>
                </div>
                {branches !== undefined ? (
                    <Branches
                        branches={branches}
                        error={branchesError}
                        syndicates={syndicates}
                    />
                ) : null}
            </div>
        </AppLayout>
    );
}
