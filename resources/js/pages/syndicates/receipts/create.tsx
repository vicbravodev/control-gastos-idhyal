import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import CompanyController from '@/actions/App/Http/Controllers/Syndicates/CompanyController';
import SyndicateReceiptController from '@/actions/App/Http/Controllers/Syndicates/SyndicateReceiptController';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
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
import { Hoja } from '@/layouts/settings/layout';
import { Field } from '@/pages/admin/_catalog';

type Option = { id: number; name: string };
type SyndicateOption = Option & { companies: Option[] };

export default function CreateSyndicateReceipt({
    syndicates,
    today,
    fromInformes,
    informesError,
}: {
    syndicates: SyndicateOption[];
    today: string;
    /** Las empresas son las que la persona tiene en Informes. */
    fromInformes: boolean;
    informesError: string | null;
}) {
    const { data, setData, post, processing, errors } = useForm({
        syndicate_id: syndicates.length === 1 ? String(syndicates[0].id) : '',
        company_id: '',
        amount_cents: 0,
        issued_on: today,
        concept: '',
    });
    const brand = usePage().props.brand.name;
    const companies =
        syndicates.find((s) => String(s.id) === data.syndicate_id)?.companies ??
        [];

    function submit(e: FormEvent) {
        e.preventDefault();
        post(SyndicateReceiptController.store.url());
    }

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Recibos',
                    href: SyndicateReceiptController.index.url(),
                },
                {
                    title: 'Nuevo recibo',
                    href: SyndicateReceiptController.create.url(),
                },
            ]}
        >
            <Head title="Nuevo recibo" />
            <form
                onSubmit={submit}
                className="flex max-w-2xl flex-col gap-6 p-4 sm:p-6"
            >
                <div className="flex flex-col gap-1">
                    <span className="t-overline">Recibos</span>
                    <h1 className="t-h1">Nuevo recibo</h1>
                    <p className="text-ink-3">
                        Sale foliado con el logo de {brand} y el del sindicato.
                        Una vez emitido no se edita: se cancela.
                    </p>
                </div>
                <Hoja title="Recibimos de">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="syndicate_id"
                            label="Sindicato"
                            error={errors.syndicate_id}
                        >
                            <Select
                                value={data.syndicate_id}
                                onValueChange={(v) => {
                                    setData((d) => ({
                                        ...d,
                                        syndicate_id: v,
                                        company_id: '',
                                    }));
                                }}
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
                            id="company_id"
                            label="Empresa"
                            error={errors.company_id}
                            hint={
                                data.syndicate_id && companies.length === 0
                                    ? 'Este sindicato aún no tiene empresas registradas.'
                                    : undefined
                            }
                        >
                            <Select
                                value={data.company_id}
                                onValueChange={(v) => setData('company_id', v)}
                                disabled={companies.length === 0}
                            >
                                <SelectTrigger id="company_id">
                                    <SelectValue placeholder="Elige la empresa" />
                                </SelectTrigger>
                                <SelectContent>
                                    {companies.map((c) => (
                                        <SelectItem
                                            key={c.id}
                                            value={String(c.id)}
                                        >
                                            {c.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                    </div>
                    {informesError ? (
                        <p
                            role="alert"
                            className="mt-3 text-sm text-danger-ink"
                        >
                            {informesError}
                        </p>
                    ) : fromInformes ? (
                        <p className="mt-3 text-sm text-ink-3">
                            Son las empresas activas que tienes en Informes.
                            ¿Falta alguna? Pide que te la asignen allá.
                        </p>
                    ) : (
                        <p className="mt-3 text-sm text-ink-3">
                            ¿No está la empresa?{' '}
                            <Link
                                href={CompanyController.index.url()}
                                className="text-brand underline"
                            >
                                Regístrala aquí
                            </Link>
                            .
                        </p>
                    )}
                </Hoja>
                <Hoja
                    title="El recibo"
                    footer={
                        <div className="flex justify-end gap-2">
                            <Button variant="outline" asChild>
                                <Link
                                    href={SyndicateReceiptController.index.url()}
                                >
                                    Cancelar
                                </Link>
                            </Button>
                            <Button type="submit" disabled={processing}>
                                Emitir recibo
                            </Button>
                        </div>
                    }
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="amount_cents"
                            label="Cantidad"
                            error={errors.amount_cents}
                            hint="Con centavos. En el PDF sale también con letra."
                        >
                            <CurrencyInput
                                id="amount_cents"
                                onChange={(c) => setData('amount_cents', c)}
                            />
                        </Field>
                        <Field
                            id="issued_on"
                            label="Fecha"
                            error={errors.issued_on}
                        >
                            <Input
                                id="issued_on"
                                type="date"
                                max={today}
                                value={data.issued_on}
                                onChange={(e) =>
                                    setData('issued_on', e.target.value)
                                }
                                required
                            />
                        </Field>
                    </div>
                    <div className="mt-4">
                        <Field
                            id="concept"
                            label="Por concepto de"
                            error={errors.concept}
                        >
                            <Textarea
                                id="concept"
                                rows={3}
                                value={data.concept}
                                onChange={(e) =>
                                    setData('concept', e.target.value)
                                }
                                placeholder="Aportación correspondiente al mes de marzo"
                                required
                            />
                        </Field>
                    </div>
                </Hoja>
            </form>
        </AppLayout>
    );
}
