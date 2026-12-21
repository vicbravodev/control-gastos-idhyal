import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ClientController from '@/actions/App/Http/Controllers/Sales/ClientController';
import ClientServiceController from '@/actions/App/Http/Controllers/Sales/ClientServiceController';
import { Monto } from '@/components/monto';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { Field, PanelForm } from '@/pages/admin/_catalog';

type ClientInfo = {
    id: number;
    name: string;
    rfc: string | null;
    is_active: boolean;
    from_informes: boolean;
};

type ServiceRow = {
    id: number;
    name: string;
    starts_on: string | null;
    ends_on: string | null;
    amount_cents: number | null;
    invoices_count: number;
    invoiced_cents: number;
    incomplete_count: number;
};

export default function ClientShow({
    client,
    services,
    canManage,
}: {
    client: ClientInfo;
    services: ServiceRow[];
    canManage: boolean;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        description: '',
        starts_on: '',
        ends_on: '',
        amount_cents: 0,
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post(ClientServiceController.store.url(client.id), {
            preserveScroll: true,
        });
    }

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Ventas', href: ClientController.index.url() },
                {
                    title: client.name,
                    href: ClientController.show.url(client.id),
                },
            ]}
        >
            <Head title={client.name} />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">Empresa cliente</span>
                    <h1 className="t-h1">{client.name}</h1>
                    <p className="text-ink-3">
                        {client.rfc ? (
                            <span className="font-mono">{client.rfc}</span>
                        ) : (
                            'Sin RFC: se toma de la primera factura.'
                        )}
                        {client.from_informes
                            ? ' · Tomada de informe mensual'
                            : ''}
                    </p>
                </div>
                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                    <section className="overflow-x-auto rounded-md border border-line bg-sheet">
                        <table className="w-full min-w-[560px] text-sm">
                            <thead className="bg-sunken text-left">
                                <tr className="t-overline">
                                    <th className="px-5 py-2.5 font-medium">
                                        Servicio
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        Periodo
                                    </th>
                                    <th className="px-3 py-2.5 text-right font-medium">
                                        Facturas
                                    </th>
                                    <th className="px-5 py-2.5 text-right font-medium">
                                        Facturado
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {services.map((s) => (
                                    <tr key={s.id} className="hover:bg-paper">
                                        <td className="px-5 py-3">
                                            <Link
                                                href={ClientServiceController.show.url(
                                                    s.id,
                                                )}
                                                className="font-medium text-brand hover:underline"
                                            >
                                                {s.name}
                                            </Link>
                                            {s.incomplete_count > 0 ? (
                                                <span className="mt-0.5 block text-xs font-medium text-danger-ink">
                                                    {s.incomplete_count === 1
                                                        ? '1 factura con evidencia pendiente'
                                                        : `${s.incomplete_count} facturas con evidencia pendiente`}
                                                </span>
                                            ) : null}
                                        </td>
                                        <td className="px-3 py-3 text-ink-2">
                                            {s.starts_on
                                                ? `${formatDate(s.starts_on)} al ${formatDate(s.ends_on)}`
                                                : '—'}
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums">
                                            {s.invoices_count}
                                        </td>
                                        <td className="px-5 py-3 text-right">
                                            <Monto cents={s.invoiced_cents} />
                                        </td>
                                    </tr>
                                ))}
                                {services.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={4}
                                            className="px-5 py-10 text-center text-ink-3"
                                        >
                                            Aún no hay servicios registrados.
                                        </td>
                                    </tr>
                                ) : null}
                            </tbody>
                        </table>
                    </section>
                    {canManage ? (
                        <div className="lg:sticky lg:top-4">
                            <PanelForm
                                title="Registrar servicio"
                                editing={null}
                                onSubmit={submit}
                                onCancel={() => reset()}
                                processing={processing}
                                submitLabel="Registrar"
                            >
                                <Field
                                    id="name"
                                    label="Servicio"
                                    error={errors.name}
                                    hint="Por ejemplo: Curso de seguridad e higiene, marzo 2026."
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
                                    id="description"
                                    label="Descripción (opcional)"
                                    error={errors.description}
                                >
                                    <Textarea
                                        id="description"
                                        rows={2}
                                        value={data.description}
                                        onChange={(e) =>
                                            setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <div className="grid grid-cols-2 gap-3">
                                    <Field
                                        id="starts_on"
                                        label="Inicio"
                                        error={errors.starts_on}
                                    >
                                        <Input
                                            id="starts_on"
                                            type="date"
                                            value={data.starts_on}
                                            onChange={(e) =>
                                                setData(
                                                    'starts_on',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="ends_on"
                                        label="Fin"
                                        error={errors.ends_on}
                                    >
                                        <Input
                                            id="ends_on"
                                            type="date"
                                            value={data.ends_on}
                                            onChange={(e) =>
                                                setData(
                                                    'ends_on',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </div>
                                <Field
                                    id="amount_cents"
                                    label="Monto acordado (opcional)"
                                    error={errors.amount_cents}
                                >
                                    <CurrencyInput
                                        id="amount_cents"
                                        value={data.amount_cents}
                                        onChange={(v) =>
                                            setData('amount_cents', v)
                                        }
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
