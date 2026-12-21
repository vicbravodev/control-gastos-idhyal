import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import CompanyController from '@/actions/App/Http/Controllers/Syndicates/CompanyController';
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

type Option = { id: number; name: string };
type CompanyRow = {
    id: number;
    name: string;
    syndicate: string;
    receipts_count: number;
};

export default function Companies({
    syndicates,
    companies,
    fromInformes,
}: {
    syndicates: Option[];
    companies: CompanyRow[];
    /** Con Informes conectado las empresas se dan de alta allá; aquí solo las que ya tienen recibos. */
    fromInformes: boolean;
}) {
    const [search, setSearch] = useState('');
    const { data, setData, post, processing, errors, reset } = useForm({
        syndicate_id: syndicates.length === 1 ? String(syndicates[0].id) : '',
        name: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post(CompanyController.store.url(), {
            preserveScroll: true,
            onSuccess: () => reset('name'),
        });
    }

    const q = search.trim().toLocaleLowerCase('es');
    const shown = companies.filter(
        (c) => !q || c.name.toLocaleLowerCase('es').includes(q),
    );

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Empresas', href: CompanyController.index.url() },
            ]}
        >
            <Head title="Empresas" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">Recibos</span>
                    <h1 className="t-h1">Empresas afiliadas</h1>
                    <p className="text-ink-3">
                        {fromInformes
                            ? 'Las empresas se dan de alta y se asignan en Informes. Aquí quedan las que ya tienen recibos, con el nombre que tenían al emitirlos.'
                            : 'A quien se le hacen los recibos. Cada empresa pertenece a un sindicato; solo ves los que tienes asignados.'}
                    </p>
                </div>
                {!fromInformes &&
                syndicates.length === 0 &&
                companies.length === 0 ? (
                    <p className="rounded-md border border-line bg-sheet p-5 text-ink-2">
                        Aún no tienes sindicatos asignados. Pídele al
                        administrador que te dé acceso a los tuyos.
                    </p>
                ) : (
                    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
                        <section className="overflow-x-auto rounded-md border border-line bg-sheet">
                            <div className="border-b border-line px-5 py-3">
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Buscar empresa"
                                    aria-label="Buscar empresa"
                                    className="max-w-xs"
                                />
                            </div>
                            <table className="w-full min-w-[480px] text-sm">
                                <thead className="bg-sunken text-left">
                                    <tr className="t-overline">
                                        <th className="px-5 py-2.5 font-medium">
                                            Empresa
                                        </th>
                                        <th className="px-3 py-2.5 font-medium">
                                            Sindicato
                                        </th>
                                        <th className="px-5 py-2.5 text-right font-medium">
                                            Recibos
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {shown.map((c) => (
                                        <tr
                                            key={c.id}
                                            className="hover:bg-paper"
                                        >
                                            <td className="px-5 py-3 font-medium">
                                                {c.name}
                                            </td>
                                            <td className="px-3 py-3">
                                                {c.syndicate}
                                            </td>
                                            <td className="px-5 py-3 text-right tabular-nums">
                                                {c.receipts_count}
                                            </td>
                                        </tr>
                                    ))}
                                    {shown.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={3}
                                                className="px-5 py-10 text-center text-ink-3"
                                            >
                                                Sin empresas.
                                            </td>
                                        </tr>
                                    ) : null}
                                </tbody>
                            </table>
                        </section>
                        {fromInformes ? null : (
                            <div className="lg:sticky lg:top-4">
                                <PanelForm
                                    title="Registrar empresa"
                                    editing={null}
                                    onSubmit={submit}
                                    onCancel={() => reset()}
                                    processing={processing}
                                    submitLabel="Registrar"
                                >
                                    <Field
                                        id="syndicate_id"
                                        label="Sindicato al que está afiliada"
                                        error={errors.syndicate_id}
                                    >
                                        <Select
                                            value={data.syndicate_id}
                                            onValueChange={(v) =>
                                                setData('syndicate_id', v)
                                            }
                                        >
                                            <SelectTrigger id="syndicate_id">
                                                <SelectValue placeholder="Elige el sindicato" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {syndicates.map((s) => (
                                                    <SelectItem
                                                        key={s.id}
                                                        value={String(s.id)}
                                                    >
                                                        {s.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </Field>
                                    <Field
                                        id="name"
                                        label="Nombre o razón social"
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
                                </PanelForm>
                            </div>
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
