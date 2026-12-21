import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import BudgetController from '@/actions/App/Http/Controllers/Budgets/BudgetController';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { BudgetFormBody } from '@/pages/budgets/_form';
import type { BudgetData, BudgetOptions } from '@/pages/budgets/_form';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Presupuestos', href: BudgetController.index.url() },
    { title: 'Nuevo', href: BudgetController.create.url() },
];

export default function BudgetsCreate(options: BudgetOptions) {
    const firstType = options.budgetableTypes[2]?.value ?? 'region';
    const { data, setData, post, processing, errors } = useForm<BudgetData>({
        budgetable_type: firstType,
        budgetable_id:
            (firstType === 'state' ? options.states : options.regions)[0]?.id ??
            0,
        period_starts_on: '',
        period_ends_on: '',
        amount_limit_cents: 0,
        priority: null,
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post(BudgetController.store.url(), { preserveScroll: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nuevo presupuesto" />
            <form
                onSubmit={submit}
                className="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6"
            >
                <div className="flex flex-col gap-1">
                    <h1 className="t-h1">Nuevo presupuesto</h1>
                    <p className="text-ink-3">
                        Define a quién cubre, en qué periodo y cuál es el tope
                        en pesos.
                    </p>
                </div>
                <BudgetFormBody
                    data={data}
                    setData={setData}
                    errors={errors}
                    options={options}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={BudgetController.index.url()}>
                                    Cancelar
                                </Link>
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing || !data.budgetable_id}
                            >
                                Guardar presupuesto
                            </Button>
                        </>
                    }
                />
            </form>
        </AppLayout>
    );
}
