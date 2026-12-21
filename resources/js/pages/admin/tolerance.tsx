import { Head, useForm } from '@inertiajs/react';
import ExpenseReportController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseReportController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';

/** Cuánto puede pasarse lo comprobado de lo aprobado sin volver a la cadena. */
export default function Tolerance({
    overCapTolerancePercent,
}: {
    overCapTolerancePercent: number;
}) {
    const form = useForm({
        over_cap_tolerance_percent: overCapTolerancePercent,
    });

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Tolerancia de excedente',
                    href: ExpenseReportController.tolerance.url(),
                },
            ]}
        >
            <Head title="Tolerancia de excedente" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <h1 className="t-h1">Tolerancia de excedente</h1>
                    <p className="max-w-2xl text-ink-3">
                        Si lo comprobado rebasa lo aprobado hasta este
                        porcentaje, contabilidad lo aprueba al revisar. Si lo
                        rebasa más, pasa otra vez por la cadena de aprobación.
                    </p>
                </div>
                <form
                    className="flex max-w-2xl flex-wrap items-end gap-3 rounded-md border border-line bg-sheet p-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(
                            ExpenseReportController.updateTolerance.url(),
                            {
                                preserveScroll: true,
                            },
                        );
                    }}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="over-cap-tolerance">Porcentaje</Label>
                        <div className="flex items-center gap-2">
                            <Input
                                id="over-cap-tolerance"
                                type="number"
                                min={0}
                                max={100}
                                step={0.5}
                                className="w-28"
                                value={form.data.over_cap_tolerance_percent}
                                onChange={(e) =>
                                    form.setData(
                                        'over_cap_tolerance_percent',
                                        Number(e.target.value),
                                    )
                                }
                            />
                            <span className="text-ink-3">%</span>
                        </div>
                        <InputError
                            message={form.errors.over_cap_tolerance_percent}
                        />
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        Guardar
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
