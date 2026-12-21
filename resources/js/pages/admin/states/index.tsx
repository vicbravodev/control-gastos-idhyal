import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import StateController from '@/actions/App/Http/Controllers/Admin/StateController';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    CatalogPage,
    CodeInput,
    Field,
    PanelForm,
} from '@/pages/admin/_catalog';
import type { CatalogCounts } from '@/pages/admin/_catalog';

type StateRow = {
    id: number;
    code: string;
    name: string;
    region: { id: number; name: string; code: string } | null;
    can_delete: boolean;
};
type Opt = { value: string; label: string };

function StatePanel({
    state,
    regions,
    done,
}: {
    state: StateRow | null;
    regions: Opt[];
    done: () => void;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        region_id: state?.region ? String(state.region.id) : '',
        code: state?.code ?? '',
        name: state?.name ?? '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: done };

        if (state) {
            put(StateController.update.url(state.id), options);
        } else {
            post(StateController.store.url(), options);
        }
    }

    return (
        <PanelForm
            title="Nuevo estado"
            editing={state?.name ?? null}
            onSubmit={submit}
            onCancel={done}
            processing={processing}
            submitLabel="Guardar estado"
        >
            <Field id="region_id" label="Región" error={errors.region_id}>
                <Select
                    value={data.region_id}
                    onValueChange={(v) => setData('region_id', v)}
                >
                    <SelectTrigger id="region_id">
                        <SelectValue placeholder="Elige la región" />
                    </SelectTrigger>
                    <SelectContent>
                        {regions.map((r) => (
                            <SelectItem key={r.value} value={r.value}>
                                {r.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </Field>
            <Field
                id="code"
                label="Código"
                error={errors.code}
                hint="Clave corta, p. ej. JAL."
            >
                <CodeInput
                    id="code"
                    value={data.code}
                    onChange={(e) => setData('code', e.target.value)}
                    placeholder="JAL"
                />
            </Field>
            <Field id="name" label="Nombre" error={errors.name}>
                <Input
                    id="name"
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                    placeholder="Jalisco"
                    required
                />
            </Field>
        </PanelForm>
    );
}

export default function AdminStatesIndex({
    states,
    regions,
    counts,
}: {
    states: StateRow[];
    regions: Opt[];
    counts: CatalogCounts;
}) {
    return (
        <CatalogPage
            tab="states"
            counts={counts}
            intro="Segundo nivel del territorio. Al dar de alta a una persona, solo se ofrecen los estados de su región."
            rows={states}
            columns={[
                { label: 'Estado', cell: (s) => s.name },
                {
                    label: 'Código',
                    cell: (s) => s.code,
                    className: 'font-mono text-[13px] text-ink-2',
                },
                {
                    label: 'Región',
                    cell: (s) => s.region?.name ?? '—',
                    className: 'text-ink-2',
                },
            ]}
            footer={(shown) => (
                <tr>
                    <td className="px-5 py-2.5" colSpan={4}>
                        {shown.length}{' '}
                        {shown.length === 1 ? 'estado' : 'estados'}
                    </td>
                </tr>
            )}
            lockNote="Un estado con presupuestos no se puede eliminar."
            canDelete={(s) => s.can_delete}
            deleteUrl={(s) => StateController.destroy.url(s.id)}
            panel={(editing, done) => (
                <StatePanel state={editing} regions={regions} done={done} />
            )}
        />
    );
}
