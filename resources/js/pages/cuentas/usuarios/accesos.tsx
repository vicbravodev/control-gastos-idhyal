import { router, usePage } from '@inertiajs/react';
import { AlertTriangle, Check, Search } from 'lucide-react';
import { useMemo, useState } from 'react';

import ConfirmationDialog from '@/components/confirmation-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import CuentasLayout, { Hoja } from '@/layouts/cuentas-layout';
import { cn } from '@/lib/utils';

import { Campo, Opciones } from './form';

type Opcion = { id: number; name: string };

type Persona = {
    id: number;
    nombre: string;
    correo: string;
    role_id: number | null;
    region_id: number | null;
    state_id: number | null;
    department_id: number | null;
    syndicate_ids: number[] | null;
};

type Catalogos = {
    roles: (Opcion & { description: string | null })[];
    regions: Opcion[];
    states: (Opcion & { region_id: number })[];
    departments: Opcion[];
    syndicates: Opcion[] | null;
};

type Cambios = {
    role_id: number | null;
    region_id: number | null;
    state_id: number | null;
    department_id: number | null;
    syndicate_ids: number[];
};

const VACIO: Cambios = {
    role_id: null,
    region_id: null,
    state_id: null,
    department_id: null,
    syndicate_ids: [],
};
const TODOS = '__todos';
const SIN = '__sin';
const NO_CAMBIAR = 'No cambiar';

const nombre = (opciones: Opcion[], id: number | null) =>
    opciones.find((o) => o.id === id)?.name;

const pasa = (filtro: string, valor: number | null) =>
    filtro === TODOS ||
    (filtro === SIN ? valor === null : String(valor) === filtro);

/** Rol, región, área y sindicatos de muchas personas a la vez, en un sistema. */
export default function Accesos({
    sistemas,
    sistema,
    error,
    catalogos,
    personas,
    sin_llegar,
}: {
    sistemas: { id: string; nombre: string }[];
    sistema: string;
    error: string | null;
    catalogos: Catalogos | null;
    personas: Persona[];
    sin_llegar: number;
}) {
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const sistemaNombre = sistemas.find((s) => s.id === sistema)?.nombre ?? '';
    const [busqueda, setBusqueda] = useState('');
    const [rol, setRol] = useState(
        personas.some((p) => p.role_id === null) ? SIN : TODOS,
    );
    const [region, setRegion] = useState(TODOS);
    const [seleccion, setSeleccion] = useState<Set<number>>(new Set());
    const [cambios, setCambios] = useState<Cambios>(VACIO);
    const [reemplazar, setReemplazar] = useState(false);
    const [confirmar, setConfirmar] = useState(false);
    const [procesando, setProcesando] = useState(false);

    const visibles = useMemo(() => {
        const q = busqueda.trim().toLowerCase();

        return personas.filter(
            (p) =>
                pasa(rol, p.role_id) &&
                pasa(region, p.region_id) &&
                (q === '' ||
                    p.nombre.toLowerCase().includes(q) ||
                    p.correo.toLowerCase().includes(q)),
        );
    }, [personas, busqueda, rol, region]);

    // Solo cuenta lo que se ve: cambiar un filtro no deja a nadie marcado a escondidas.
    const elegidas = visibles.filter((p) => seleccion.has(p.id));
    const n = elegidas.length;
    const gente = n === 1 ? '1 persona' : `${n} personas`;
    const todas = n > 0 && n === visibles.length;

    const marcar = (ids: number[], on: boolean) =>
        setSeleccion((s) => {
            const next = new Set(s);
            ids.forEach((id) => (on ? next.add(id) : next.delete(id)));

            return next;
        });

    if (catalogos === null) {
        return (
            <Marco {...{ sistemas, sistema }}>
                <Hoja title={`En ${sistemaNombre}`}>
                    <p className="flex items-start gap-2.5 text-sm text-ink-2">
                        <AlertTriangle
                            className="mt-0.5 size-4 shrink-0 text-pending-ink"
                            aria-hidden
                        />
                        {error}
                    </p>
                </Hoja>
            </Marco>
        );
    }

    const poner = (c: Partial<Cambios>) => setCambios((d) => ({ ...d, ...c }));
    const resumen = [
        nombre(catalogos.roles, cambios.role_id),
        nombre(catalogos.departments, cambios.department_id),
        nombre(catalogos.regions, cambios.region_id),
        nombre(catalogos.states, cambios.state_id),
        ...(catalogos.syndicates ?? [])
            .filter((s) => cambios.syndicate_ids.includes(s.id))
            .map((s) => s.name),
    ].filter(Boolean);
    const conOtroRol =
        cambios.role_id === null
            ? 0
            : elegidas.filter(
                  (p) => p.role_id !== null && p.role_id !== cambios.role_id,
              ).length;

    const guardar = () =>
        router.put(
            `/usuarios/accesos/${sistema}`,
            {
                ids: elegidas.map((p) => p.id),
                // Lo que no se eligió no se manda: así el sistema no lo toca.
                ...Object.fromEntries(
                    Object.entries(cambios).filter(([, v]) =>
                        Array.isArray(v) ? v.length > 0 : v !== null,
                    ),
                ),
                ...(cambios.syndicate_ids.length > 0
                    ? { reemplazar_sindicatos: reemplazar }
                    : {}),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcesando(true),
                onSuccess: () => setSeleccion(new Set()),
                onFinish: () => {
                    setProcesando(false);
                    setConfirmar(false);
                },
            },
        );

    const sinRol = personas.filter((p) => p.role_id === null).length;

    return (
        <Marco {...{ sistemas, sistema }}>
            {errors.personas || errors.acceso ? (
                <div
                    role="alert"
                    className="rounded-md border border-line bg-danger-soft px-5 py-3 text-sm whitespace-pre-line text-danger-ink"
                >
                    {errors.personas ? (
                        <b className="block font-semibold">
                            No se cambiaron estas personas:
                        </b>
                    ) : null}
                    {errors.acceso ?? errors.personas}
                </div>
            ) : null}

            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
                <section className="min-w-0 overflow-hidden rounded-md border border-line bg-sheet">
                    <div className="flex flex-wrap items-center gap-2 border-b border-line px-5 py-4">
                        <Filtro
                            etiqueta="Rol"
                            value={rol}
                            onChange={setRol}
                            opciones={catalogos.roles}
                            todos="Todos los roles"
                            sin={`Sin rol (${sinRol})`}
                        />
                        <Filtro
                            etiqueta="Región"
                            value={region}
                            onChange={setRegion}
                            opciones={catalogos.regions}
                            todos="Todas las regiones"
                            sin="Sin región"
                        />
                        <label className="flex h-9 w-full items-center gap-2 rounded-sm border border-line-strong bg-sheet px-2.5 sm:w-60">
                            <Search className="size-4 text-ink-3" aria-hidden />
                            <input
                                value={busqueda}
                                onChange={(e) => setBusqueda(e.target.value)}
                                placeholder="Nombre o correo"
                                aria-label="Buscar por nombre o correo"
                                autoComplete="off"
                                spellCheck={false}
                                className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-ink-3"
                            />
                        </label>
                    </div>

                    <label className="flex cursor-pointer items-center gap-3 border-b border-line bg-sunken px-5 py-2.5 text-sm">
                        <Checkbox
                            checked={todas ? true : n > 0 && 'indeterminate'}
                            disabled={visibles.length === 0}
                            onCheckedChange={() =>
                                marcar(
                                    visibles.map((p) => p.id),
                                    !todas,
                                )
                            }
                        />
                        <span className="tabular-nums">
                            {n > 0
                                ? `${n} de ${visibles.length} seleccionadas`
                                : `Seleccionar a ${visibles.length === 1 ? 'la única' : `las ${visibles.length}`} de esta lista`}
                        </span>
                    </label>

                    {visibles.length === 0 ? (
                        <p className="px-6 py-16 text-center text-ink-3">
                            No hay personas con estos filtros.
                        </p>
                    ) : (
                        <ul className="max-h-[65vh] divide-y divide-line overflow-y-auto">
                            {visibles.map((p) => (
                                <li key={p.id}>
                                    <label
                                        className={cn(
                                            'flex cursor-pointer items-start gap-3 px-5 py-2.5 hover:bg-paper',
                                            seleccion.has(p.id) &&
                                                'bg-brand-soft/40',
                                        )}
                                    >
                                        <Checkbox
                                            className="mt-1"
                                            aria-label={`Seleccionar a ${p.nombre}`}
                                            checked={seleccion.has(p.id)}
                                            onCheckedChange={(on) =>
                                                marcar([p.id], on === true)
                                            }
                                        />
                                        <span className="grid min-w-0 flex-1 gap-x-4 sm:grid-cols-2">
                                            <span className="min-w-0">
                                                <span className="block truncate text-sm font-medium">
                                                    {p.nombre}
                                                </span>
                                                <span className="block truncate text-[13px] text-ink-3">
                                                    {p.correo}
                                                </span>
                                            </span>
                                            <Actual
                                                p={p}
                                                catalogos={catalogos}
                                            />
                                        </span>
                                    </label>
                                </li>
                            ))}
                        </ul>
                    )}

                    {sin_llegar > 0 ? (
                        <p className="border-t border-line px-5 py-3 text-[13px] text-ink-3">
                            {sin_llegar === 1
                                ? '1 persona aún no llega'
                                : `${sin_llegar} personas aún no llegan`}{' '}
                            a {sistemaNombre} y no aparece
                            {sin_llegar === 1 ? '' : 'n'} aquí.
                        </p>
                    ) : null}
                </section>

                <form
                    className="lg:sticky lg:top-20"
                    onSubmit={(e) => {
                        e.preventDefault();
                        setConfirmar(true);
                    }}
                >
                    <Hoja
                        title="Qué asignar"
                        description="Lo que dejes en «No cambiar» se queda como está en cada persona."
                        footer={
                            <Button
                                disabled={
                                    procesando ||
                                    n === 0 ||
                                    resumen.length === 0
                                }
                            >
                                <Check />
                                {n === 0
                                    ? 'Selecciona personas'
                                    : `Asignar a ${gente}`}
                            </Button>
                        }
                    >
                        <div className="grid gap-5">
                            <Campo
                                id="rol"
                                title="Rol"
                                error={errors.role_id}
                                hint={
                                    catalogos.roles.find(
                                        (r) => r.id === cambios.role_id,
                                    )?.description ?? undefined
                                }
                            >
                                <Opciones
                                    id="rol"
                                    value={cambios.role_id}
                                    opciones={catalogos.roles}
                                    placeholder={NO_CAMBIAR}
                                    onChange={(v) => poner({ role_id: v })}
                                />
                            </Campo>
                            <Campo
                                id="region"
                                title="Región"
                                error={errors.region_id}
                                hint={
                                    cambios.region_id !== null &&
                                    cambios.state_id === null
                                        ? 'A quien cambie de región se le quita el estado que tenía.'
                                        : undefined
                                }
                            >
                                <Opciones
                                    id="region"
                                    value={cambios.region_id}
                                    opciones={catalogos.regions}
                                    placeholder={NO_CAMBIAR}
                                    onChange={(v) =>
                                        poner({ region_id: v, state_id: null })
                                    }
                                />
                            </Campo>
                            <Campo
                                id="estado"
                                title="Estado"
                                error={errors.state_id}
                            >
                                <Opciones
                                    id="estado"
                                    value={cambios.state_id}
                                    opciones={catalogos.states.filter(
                                        (s) =>
                                            s.region_id === cambios.region_id,
                                    )}
                                    disabled={cambios.region_id === null}
                                    placeholder={
                                        cambios.region_id === null
                                            ? 'Elige primero la región'
                                            : 'Sin elegir'
                                    }
                                    onChange={(v) => poner({ state_id: v })}
                                />
                            </Campo>
                            <Campo
                                id="area"
                                title="Área"
                                error={errors.department_id}
                            >
                                <Opciones
                                    id="area"
                                    value={cambios.department_id}
                                    opciones={catalogos.departments}
                                    placeholder={NO_CAMBIAR}
                                    onChange={(v) =>
                                        poner({ department_id: v })
                                    }
                                />
                            </Campo>
                            {catalogos.syndicates?.length ? (
                                <fieldset className="grid gap-2">
                                    <legend className="mb-2 text-sm font-medium">
                                        Sindicatos que ven
                                    </legend>
                                    {catalogos.syndicates.map((s) => (
                                        <label
                                            key={s.id}
                                            className="flex cursor-pointer items-center gap-2.5 text-sm"
                                        >
                                            <Checkbox
                                                checked={cambios.syndicate_ids.includes(
                                                    s.id,
                                                )}
                                                onCheckedChange={(on) =>
                                                    poner({
                                                        syndicate_ids:
                                                            on === true
                                                                ? [
                                                                      ...cambios.syndicate_ids,
                                                                      s.id,
                                                                  ]
                                                                : cambios.syndicate_ids.filter(
                                                                      (x) =>
                                                                          x !==
                                                                          s.id,
                                                                  ),
                                                    })
                                                }
                                            />
                                            {s.name}
                                        </label>
                                    ))}
                                    {cambios.syndicate_ids.length > 0 ? (
                                        <label className="mt-1 flex cursor-pointer items-start gap-2.5 border-t border-line pt-3 text-sm">
                                            <Checkbox
                                                className="mt-0.5"
                                                checked={reemplazar}
                                                onCheckedChange={(on) =>
                                                    setReemplazar(on === true)
                                                }
                                            />
                                            <span>
                                                Quitar los que ya tenían
                                                <span className="block text-xs text-ink-3">
                                                    Si no, estos se suman a los
                                                    que ya ven.
                                                </span>
                                            </span>
                                        </label>
                                    ) : null}
                                    <InputError
                                        message={errors.syndicate_ids}
                                    />
                                </fieldset>
                            ) : null}
                        </div>
                    </Hoja>
                </form>
            </div>

            <ConfirmationDialog
                open={confirmar}
                onOpenChange={setConfirmar}
                title={`¿Asignar a ${gente} en ${sistemaNombre}?`}
                description={`${resumen.join(' · ')}.${
                    conOtroRol > 0
                        ? ` ${conOtroRol === 1 ? '1 ya tiene otro rol y se le cambia' : `${conOtroRol} ya tienen otro rol y se les cambia`}.`
                        : ''
                }${
                    reemplazar && cambios.syndicate_ids.length > 0
                        ? ' Se quitan los sindicatos que ya tenían.'
                        : ''
                }`}
                confirmLabel="Asignar"
                processing={procesando}
                onConfirm={guardar}
            />
        </Marco>
    );
}

function Marco({
    sistemas,
    sistema,
    children,
}: {
    sistemas: { id: string; nombre: string }[];
    sistema: string;
    children: React.ReactNode;
}) {
    return (
        <CuentasLayout
            title="Asignar roles"
            overline="Administración · Personas"
            back={{ href: '/usuarios', label: 'Usuarios' }}
            description="Elige a las personas y dales el mismo rol, región, área o sindicatos de una vez. Se guarda en cada sistema, con los permisos que tú tienes allá."
        >
            {sistemas.length > 1 ? (
                <nav className="flex flex-wrap gap-2" aria-label="Sistema">
                    {sistemas.map((s) => (
                        <a
                            key={s.id}
                            href={`/usuarios/accesos?sistema=${s.id}`}
                            aria-current={s.id === sistema ? 'page' : undefined}
                            className="inline-flex h-9 items-center rounded-sm border border-line-strong bg-sheet px-3.5 text-sm font-medium aria-[current=page]:border-ink aria-[current=page]:bg-ink aria-[current=page]:text-sheet"
                        >
                            {s.nombre}
                        </a>
                    ))}
                </nav>
            ) : null}
            {children}
        </CuentasLayout>
    );
}

function Actual({ p, catalogos }: { p: Persona; catalogos: Catalogos }) {
    const rol = nombre(catalogos.roles, p.role_id);
    const detalle = [
        nombre(catalogos.regions, p.region_id),
        nombre(catalogos.states, p.state_id),
        nombre(catalogos.departments, p.department_id),
        ...(catalogos.syndicates ?? [])
            .filter((s) => p.syndicate_ids?.includes(s.id))
            .map((s) => s.name),
    ].filter(Boolean);

    return (
        <span className="min-w-0 text-[13px]">
            <span className={cn('block', rol ? 'text-ink-2' : 'text-ink-3')}>
                {rol ?? 'Sin rol'}
            </span>
            {detalle.length > 0 ? (
                <span className="block text-ink-3">{detalle.join(' · ')}</span>
            ) : null}
        </span>
    );
}

function Filtro({
    etiqueta,
    value,
    onChange,
    opciones,
    todos,
    sin,
}: {
    etiqueta: string;
    value: string;
    onChange: (v: string) => void;
    opciones: Opcion[];
    todos: string;
    sin: string;
}) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger className="w-48" aria-label={etiqueta}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={TODOS}>{todos}</SelectItem>
                <SelectItem value={SIN}>{sin}</SelectItem>
                {opciones.map((o) => (
                    <SelectItem key={o.id} value={String(o.id)}>
                        {o.name}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
