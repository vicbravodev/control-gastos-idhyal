import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import ClientController from '@/actions/App/Http/Controllers/Sales/ClientController';
import { ActivePill } from '@/components/active-pill';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { Field, PanelForm } from '@/pages/admin/_catalog';

type ClientRow = {
    id: number;
    name: string;
    rfc: string | null;
    is_active: boolean;
    from_informes: boolean;
    services_count: number;
};

type InformesOptions = {
    options: { id: number; name: string }[];
    error: string | null;
};

/** Empresa elegida de informe mensual. */
function FromInformes({ informes }: { informes?: InformesOptions }) {
    const { data, setData, post, processing, errors } = useForm({
        informes_id: '',
    });

    if (!informes) {
        return (
            <p className="text-sm text-ink-3">
                Cargando empresas de informe mensual…
            </p>
        );
    }

    if (informes.error) {
        return <p className="text-sm text-danger-ink">{informes.error}</p>;
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        post(ClientController.store.url(), { preserveScroll: true });
    }

    return (
        <PanelForm
            title="Agregar de informe mensual"
            editing={null}
            onSubmit={submit}
            onCancel={() => setData('informes_id', '')}
            processing={processing}
            submitLabel="Agregar"
        >
            <Field
                id="informes_id"
                label="Empresa"
                error={errors.informes_id}
                hint="Las que ya están en el catálogo no aparecen."
            >
                <Select
                    value={data.informes_id}
                    onValueChange={(v) => setData('informes_id', v)}
                >
                    <SelectTrigger id="informes_id">
                        <SelectValue placeholder="Elige la empresa" />
                    </SelectTrigger>
                    <SelectContent>
                        {informes.options.map((o) => (
                            <SelectItem key={o.id} value={String(o.id)}>
                                {o.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </Field>
        </PanelForm>
    );
}

export default function ClientsIndex({
    clients,
    canManage,
    informes,
    informesEnabled,
}: {
    clients: ClientRow[];
    canManage: boolean;
    informes?: InformesOptions;
    informesEnabled: boolean;
}) {
    const [search, setSearch] = useState('');
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        rfc: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post(ClientController.store.url(), { preserveScroll: true });
    }

    const q = search.trim().toLocaleLowerCase('es');
    const shown = clients.filter(
        (c) =>
            !q ||
            c.name.toLocaleLowerCase('es').includes(q) ||
            (c.rfc ?? '').toLocaleLowerCase('es').includes(q),
    );

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Ventas', href: ClientController.index.url() },
            ]}
        >
            <Head title="Empresas cliente" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">Ventas</span>
                    <h1 className="t-h1">Empresas cliente</h1>
                    <p className="text-ink-3">
                        A quién se le dan servicios y se le factura. Cada
                        factura emitida guarda la evidencia de que el servicio
                        se dio y se cobró.
                    </p>
                </div>
                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                    <section className="overflow-x-auto rounded-md border border-line bg-sheet">
                        <div className="border-b border-line px-5 py-3">
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Buscar por nombre o RFC"
                                aria-label="Buscar empresa"
                                className="max-w-xs"
                            />
                        </div>
                        <table className="w-full min-w-[520px] text-sm">
                            <thead className="bg-sunken text-left">
                                <tr className="t-overline">
                                    <th className="px-5 py-2.5 font-medium">
                                        Empresa
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        RFC
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        Estado
                                    </th>
                                    <th className="px-5 py-2.5 text-right font-medium">
                                        Servicios
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {shown.map((c) => (
                                    <tr key={c.id} className="hover:bg-paper">
                                        <td className="px-5 py-3">
                                            <Link
                                                href={ClientController.show.url(
                                                    c.id,
                                                )}
                                                className="font-medium text-brand hover:underline"
                                            >
                                                {c.name}
                                            </Link>
                                            {c.from_informes ? (
                                                <span className="ms-2 text-xs text-ink-3">
                                                    informe mensual
                                                </span>
                                            ) : null}
                                        </td>
                                        <td className="px-3 py-3 font-mono text-xs">
                                            {c.rfc ?? '—'}
                                        </td>
                                        <td className="px-3 py-3">
                                            <ActivePill active={c.is_active} />
                                        </td>
                                        <td className="px-5 py-3 text-right tabular-nums">
                                            {c.services_count}
                                        </td>
                                    </tr>
                                ))}
                                {shown.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={4}
                                            className="px-5 py-10 text-center text-ink-3"
                                        >
                                            Sin empresas.
                                        </td>
                                    </tr>
                                ) : null}
                            </tbody>
                        </table>
                    </section>
                    {canManage ? (
                        <div className="flex flex-col gap-4 lg:sticky lg:top-4">
                            {informesEnabled ? (
                                <InformesLoader informes={informes} />
                            ) : null}
                            <PanelForm
                                title="Dar de alta una empresa"
                                editing={null}
                                onSubmit={submit}
                                onCancel={() => reset()}
                                processing={processing}
                                submitLabel="Registrar"
                            >
                                <Field
                                    id="name"
                                    label="Razón social"
                                    error={errors.name}
                                >
                                    <Input
                                        id="name"
                                        value={data.name}
                                        onChange={(e) =>
                                            setData('name', e.target.value)
                                        }
                                        required
                                    />
                                </Field>
                                <Field
                                    id="rfc"
                                    label="RFC"
                                    error={errors.rfc}
                                    hint="Si lo dejas vacío, se toma de la primera factura."
                                >
                                    <Input
                                        id="rfc"
                                        value={data.rfc}
                                        onChange={(e) =>
                                            setData(
                                                'rfc',
                                                e.target.value.toUpperCase(),
                                            )
                                        }
                                        maxLength={13}
                                        className="font-mono"
                                    />
                                </Field>
                            </PanelForm>
                        </div>
                    ) : null}
                </div>
            </div>
        </AppLayout>
    );
}

/** Pide la lista de informe mensual solo cuando se muestra el panel. */
function InformesLoader({ informes }: { informes?: InformesOptions }) {
    const loaded = informes !== undefined;

    useEffect(() => {
        if (!loaded) {
            router.reload({ only: ['informes'] });
        }
    }, [loaded]);

    return <FromInformes informes={informes} />;
}
