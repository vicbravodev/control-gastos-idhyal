import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import DepartmentController from '@/actions/App/Http/Controllers/Admin/DepartmentController';
import { ActivePill } from '@/components/active-pill';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    CatalogPage,
    CodeInput,
    Field,
    PanelForm,
} from '@/pages/admin/_catalog';
import type { CatalogCounts } from '@/pages/admin/_catalog';

type DepartmentRow = {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
    position: number;
    users_count: number;
};

function DepartmentPanel({
    department,
    nextPosition,
    done,
}: {
    department: DepartmentRow | null;
    nextPosition: number;
    done: () => void;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        code: department?.code ?? '',
        name: department?.name ?? '',
        position: department?.position ?? nextPosition,
        is_active: department?.is_active ?? true,
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: done };

        if (department) {
            put(DepartmentController.update.url(department.id), options);
        } else {
            post(DepartmentController.store.url(), options);
        }
    }

    return (
        <PanelForm
            title="Nuevo departamento"
            editing={department?.name ?? null}
            onSubmit={submit}
            onCancel={done}
            processing={processing}
            submitLabel="Guardar departamento"
        >
            <Field id="code" label="Código" error={errors.code}>
                <CodeInput
                    id="code"
                    value={data.code}
                    onChange={(e) => setData('code', e.target.value)}
                    placeholder="OPS"
                />
            </Field>
            <Field id="name" label="Nombre" error={errors.name}>
                <Input
                    id="name"
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                    placeholder="Operaciones"
                    required
                />
            </Field>
            <Field
                id="position"
                label="Orden"
                error={errors.position}
                hint="Posición en las listas; el menor va primero."
            >
                <Input
                    id="position"
                    type="number"
                    min={0}
                    className="w-32 tabular-nums"
                    value={data.position}
                    onChange={(e) =>
                        setData('position', Number(e.target.value))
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
                        Se ofrece al dar de alta a una persona.
                    </span>
                </span>
            </label>
        </PanelForm>
    );
}

export default function AdminDepartmentsIndex({
    departments,
    counts,
    nextPosition,
}: {
    departments: DepartmentRow[];
    counts: CatalogCounts;
    nextPosition: number;
}) {
    return (
        <CatalogPage
            tab="departments"
            counts={counts}
            intro="Las áreas de la empresa. Cada persona pertenece a un departamento."
            rows={departments}
            columns={[
                { label: 'Departamento', cell: (d) => d.name },
                {
                    label: 'Código',
                    cell: (d) => d.code,
                    className: 'font-mono text-[13px] text-ink-2',
                },
                {
                    label: 'Orden',
                    align: 'right',
                    cell: (d) => d.position,
                    className: 'text-ink-2',
                },
                {
                    label: 'Estado',
                    cell: (d) => <ActivePill active={d.is_active} />,
                },
                {
                    label: 'Personas',
                    align: 'right',
                    cell: (d) => d.users_count,
                },
            ]}
            footer={(shown) => (
                <tr>
                    <td className="px-5 py-2.5" colSpan={4}>
                        {shown.length}{' '}
                        {shown.length === 1 ? 'departamento' : 'departamentos'}
                    </td>
                    <td className="px-3 py-2.5 text-right tabular-nums">
                        {shown.reduce((s, d) => s + d.users_count, 0)}
                    </td>
                    <td />
                </tr>
            )}
            lockNote="Un departamento con personas no se puede eliminar: desactívalo o mueve antes a sus personas."
            canDelete={(d) => d.users_count === 0}
            deleteUrl={(d) => DepartmentController.destroy.url(d.id)}
            panel={(editing, done) => (
                <DepartmentPanel
                    department={editing}
                    nextPosition={nextPosition}
                    done={done}
                />
            )}
        />
    );
}
