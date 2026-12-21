import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import RegionController from '@/actions/App/Http/Controllers/Admin/RegionController';
import { Input } from '@/components/ui/input';
import {
    CatalogPage,
    CodeInput,
    Field,
    PanelForm,
} from '@/pages/admin/_catalog';
import type { CatalogCounts } from '@/pages/admin/_catalog';

type RegionRow = {
    id: number;
    code: string;
    name: string;
    states_count: number;
    state_names: string[];
    can_delete: boolean;
};

function RegionPanel({
    region,
    done,
}: {
    region: RegionRow | null;
    done: () => void;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        code: region?.code ?? '',
        name: region?.name ?? '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: done };

        if (region) {
            put(RegionController.update.url(region.id), options);
        } else {
            post(RegionController.store.url(), options);
        }
    }

    return (
        <PanelForm
            title="Nueva región"
            editing={region?.name ?? null}
            onSubmit={submit}
            onCancel={done}
            processing={processing}
            submitLabel="Guardar región"
        >
            <Field id="code" label="Código" error={errors.code}>
                <CodeInput
                    id="code"
                    value={data.code}
                    onChange={(e) => setData('code', e.target.value)}
                    placeholder="CENTRO"
                />
            </Field>
            <Field id="name" label="Nombre" error={errors.name}>
                <Input
                    id="name"
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                    placeholder="Región Centro"
                    required
                />
            </Field>
        </PanelForm>
    );
}

export default function AdminRegionsIndex({
    regions,
    counts,
}: {
    regions: RegionRow[];
    counts: CatalogCounts;
}) {
    return (
        <CatalogPage
            tab="regions"
            counts={counts}
            intro="Primer nivel del territorio. Cada estado pertenece a una región."
            rows={regions}
            columns={[
                { label: 'Región', cell: (r) => r.name },
                {
                    label: 'Código',
                    cell: (r) => r.code,
                    className: 'font-mono text-[13px] text-ink-2',
                },
                {
                    label: 'Estados que agrupa',
                    cell: (r) => r.state_names.join(', ') || '—',
                    className: 'text-ink-2',
                },
                {
                    label: 'Estados',
                    align: 'right',
                    cell: (r) => r.states_count,
                },
            ]}
            footer={(shown) => (
                <tr>
                    <td className="px-5 py-2.5" colSpan={3}>
                        {shown.length}{' '}
                        {shown.length === 1 ? 'región' : 'regiones'}
                    </td>
                    <td className="px-3 py-2.5 text-right tabular-nums">
                        {shown.reduce((s, r) => s + r.states_count, 0)}
                    </td>
                    <td />
                </tr>
            )}
            lockNote="Una región con estados o presupuestos no se puede eliminar: mueve o elimina antes sus estados."
            canDelete={(r) => r.can_delete}
            deleteUrl={(r) => RegionController.destroy.url(r.id)}
            panel={(editing, done) => (
                <RegionPanel region={editing} done={done} />
            )}
        />
    );
}
