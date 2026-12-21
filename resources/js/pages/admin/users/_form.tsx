import { Link, usePage } from '@inertiajs/react';
import { Check, Info } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useState } from 'react';
import RegionStatesController from '@/actions/App/Http/Controllers/Admin/RegionStatesController';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Checkbox } from '@/components/ui/checkbox';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Hoja } from '@/layouts/settings/layout';

export const NONE = '__none__';

export type RoleOpt = {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    permissions: string[];
};
type Opt = { id: number; name: string | null; code: string | null };

export type UserOptions = {
    roles: RoleOpt[];
    regions: Opt[];
    departments: Opt[];
    permissionsTotal: number;
    /** Solo en marcas con sindicatos. */
    syndicates?: { id: number; name: string }[] | null;
};

export type UserData = {
    name: string;
    email: string;
    username: string;
    phone: string;
    gender: string;
    hire_date: string;
    role_id: string;
    region_id: string;
    state_id: string;
    department_id: string;
    password?: string;
    password_confirmation?: string;
    syndicate_ids?: number[];
};

/** Lo que el servidor espera: vacíos como null y ids como número. */
export function toPayload(d: UserData) {
    const id = (v: string) => (v === NONE ? null : Number(v));

    return {
        ...d,
        username: d.username || null,
        phone: d.phone || null,
        gender: d.gender === NONE ? null : d.gender,
        hire_date: d.hire_date || null,
        role_id: id(d.role_id),
        region_id: id(d.region_id),
        state_id: id(d.state_id),
        department_id: id(d.department_id),
    };
}

const label = (o: Opt) => o.name ?? o.code ?? `#${o.id}`;

function Campo({
    id,
    title,
    optional,
    error,
    hint,
    children,
}: {
    id?: string;
    title: string;
    optional?: boolean;
    error?: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={id}>
                {title}
                {optional ? (
                    <span className="font-normal text-ink-3"> (opcional)</span>
                ) : null}
            </Label>
            {children}
            {hint ? <p className="text-xs text-ink-3">{hint}</p> : null}
            <InputError message={error} />
        </div>
    );
}

function Opciones({
    value,
    onChange,
    none,
    options,
    id,
    disabled,
}: {
    value: string;
    onChange: (v: string) => void;
    none: string;
    options: Opt[];
    id: string;
    disabled?: boolean;
}) {
    return (
        <Select value={value} onValueChange={onChange} disabled={disabled}>
            <SelectTrigger id={id}>
                <SelectValue placeholder={none} />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={NONE}>{none}</SelectItem>
                {options.map((o) => (
                    <SelectItem key={o.id} value={String(o.id)}>
                        {label(o)}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

/** Las hojas del usuario (identidad, organización, contraseña) y el panel del rol. */
export function UserFormBody({
    data,
    setData,
    errors,
    options,
    withPassword,
    actions,
}: {
    data: UserData;
    setData: <K extends keyof UserData>(k: K, v: UserData[K]) => void;
    errors: Partial<Record<keyof UserData, string>>;
    options: UserOptions;
    withPassword: boolean;
    actions: ReactNode;
}) {
    // Con cuentas, nombre y correo se cambian allá.
    const fromCuentas = Boolean(usePage().props.cuentas?.url);
    const [states, setStates] = useState<Opt[]>([]);
    // Sin región no hay estados que elegir.
    const visibleStates = data.region_id === NONE ? [] : states;

    useEffect(() => {
        if (data.region_id === NONE) {
            return;
        }

        let cancelled = false;
        fetch(RegionStatesController.url(Number(data.region_id)), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        })
            .then((r) => r.json())
            .then((b: { data: Opt[] }) => !cancelled && setStates(b.data ?? []))
            .catch(() => !cancelled && setStates([]));

        return () => {
            cancelled = true;
        };
    }, [data.region_id]);

    const role = options.roles.find((r) => String(r.id) === data.role_id);
    const footer = withPassword ? null : actions;

    return (
        <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
            <div className="flex min-w-0 flex-col gap-6">
                <Hoja title="Identidad">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Campo id="name" title="Nombre" error={errors.name}>
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(e) =>
                                    setData('name', e.target.value)
                                }
                                placeholder="Nombre y apellidos"
                                autoComplete="off"
                                readOnly={fromCuentas}
                                required
                            />
                        </Campo>
                        <Campo id="email" title="Correo" error={errors.email}>
                            <Input
                                id="email"
                                type="email"
                                value={data.email}
                                onChange={(e) =>
                                    setData('email', e.target.value)
                                }
                                placeholder="persona@empresa.com"
                                autoComplete="off"
                                spellCheck={false}
                                readOnly={fromCuentas}
                                required
                            />
                        </Campo>
                        <Campo
                            id="username"
                            title="Usuario"
                            optional
                            error={errors.username}
                        >
                            <Input
                                id="username"
                                value={data.username}
                                onChange={(e) =>
                                    setData('username', e.target.value)
                                }
                                autoComplete="off"
                                spellCheck={false}
                            />
                        </Campo>
                        <Campo
                            id="phone"
                            title="Teléfono"
                            optional
                            error={errors.phone}
                        >
                            <Input
                                id="phone"
                                type="tel"
                                value={data.phone}
                                onChange={(e) =>
                                    setData('phone', e.target.value)
                                }
                                autoComplete="off"
                            />
                        </Campo>
                        <Campo
                            id="gender"
                            title="Género"
                            optional
                            error={errors.gender}
                        >
                            <Select
                                value={data.gender}
                                onValueChange={(v) => setData('gender', v)}
                            >
                                <SelectTrigger id="gender">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={NONE}>
                                        Sin especificar
                                    </SelectItem>
                                    <SelectItem value="male">
                                        Masculino
                                    </SelectItem>
                                    <SelectItem value="female">
                                        Femenino
                                    </SelectItem>
                                    <SelectItem value="prefer_not_to_say">
                                        Prefiero no especificar
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </Campo>
                        <Campo
                            id="hire_date"
                            title="Fecha de ingreso"
                            // Al crear es obligatoria; después se puede dejar vacía.
                            optional={!withPassword}
                            error={errors.hire_date}
                            hint="No admite fechas futuras."
                        >
                            <DatePicker
                                id="hire_date"
                                value={data.hire_date}
                                onChange={(v) => setData('hire_date', v)}
                                disableFuture
                            />
                        </Campo>
                    </div>
                </Hoja>

                <Hoja title="Lugar en la organización" footer={footer}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Campo id="role_id" title="Rol" error={errors.role_id}>
                            <Opciones
                                id="role_id"
                                value={data.role_id}
                                onChange={(v) => setData('role_id', v)}
                                none="Sin rol"
                                options={options.roles.map((r) => ({
                                    id: r.id,
                                    name: r.name,
                                    code: null,
                                }))}
                            />
                        </Campo>
                        <Campo
                            id="department_id"
                            title="Departamento"
                            error={errors.department_id}
                        >
                            <Opciones
                                id="department_id"
                                value={data.department_id}
                                onChange={(v) => setData('department_id', v)}
                                none="Sin departamento"
                                options={options.departments}
                            />
                        </Campo>
                        <Campo
                            id="region_id"
                            title="Región"
                            error={errors.region_id}
                        >
                            <Opciones
                                id="region_id"
                                value={data.region_id}
                                onChange={(v) => {
                                    setData('region_id', v);
                                    // El estado anterior ya no aplica a otra región.
                                    setData('state_id', NONE);
                                }}
                                none="Sin región"
                                options={options.regions}
                            />
                        </Campo>
                        <Campo
                            id="state_id"
                            title="Estado"
                            error={errors.state_id}
                            hint="Elige primero la región: solo se ofrecen sus estados."
                        >
                            <Opciones
                                id="state_id"
                                value={data.state_id}
                                onChange={(v) => setData('state_id', v)}
                                none="Sin estado"
                                options={visibleStates}
                                disabled={data.region_id === NONE}
                            />
                        </Campo>
                        {options.syndicates && data.syndicate_ids ? (
                            <SyndicateScope
                                syndicates={options.syndicates}
                                value={data.syndicate_ids}
                                onChange={(ids) =>
                                    setData('syndicate_ids', ids)
                                }
                            />
                        ) : null}
                    </div>
                </Hoja>

                {withPassword ? (
                    <Hoja title="Contraseña inicial" footer={actions}>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Campo
                                id="password"
                                title="Contraseña"
                                error={errors.password}
                            >
                                <PasswordInput
                                    id="password"
                                    value={data.password}
                                    onChange={(e) =>
                                        setData('password', e.target.value)
                                    }
                                    autoComplete="new-password"
                                    required
                                />
                            </Campo>
                            <Campo
                                id="password_confirmation"
                                title="Confirmar contraseña"
                                error={errors.password_confirmation}
                            >
                                <PasswordInput
                                    id="password_confirmation"
                                    value={data.password_confirmation}
                                    onChange={(e) =>
                                        setData(
                                            'password_confirmation',
                                            e.target.value,
                                        )
                                    }
                                    autoComplete="new-password"
                                    required
                                />
                            </Campo>
                        </div>
                    </Hoja>
                ) : null}
            </div>

            <aside className="flex flex-col gap-5">
                <section className="rounded-md border border-line bg-sheet">
                    <div className="flex items-start justify-between gap-2 border-b border-line px-5 py-3">
                        <div>
                            <span className="t-overline">
                                Con el rol elegido
                            </span>
                            <p className="font-semibold">
                                {role?.name ?? 'Sin rol'}
                            </p>
                        </div>
                        {role ? (
                            <span className="rounded-xs bg-sunken px-1.5 py-0.5 text-xs text-ink-2 tabular-nums">
                                {role.permissions.length} de{' '}
                                {options.permissionsTotal}
                            </span>
                        ) : null}
                    </div>
                    <div className="flex flex-col gap-3 p-5 text-sm">
                        {role ? (
                            <>
                                {role.description ? (
                                    <p className="text-ink-2">
                                        {role.description}
                                    </p>
                                ) : null}
                                <ul className="flex max-h-64 flex-col gap-1.5 overflow-y-auto">
                                    {role.permissions.map((p) => (
                                        <li key={p} className="flex gap-2">
                                            <Check
                                                className="mt-0.5 size-4 shrink-0 text-done-ink"
                                                aria-hidden
                                            />
                                            {p}
                                        </li>
                                    ))}
                                </ul>
                            </>
                        ) : (
                            <p className="text-ink-3">
                                Sin rol, la persona entra pero no puede hacer
                                nada.
                            </p>
                        )}
                        <Link
                            href={RoleController.index.url()}
                            className="text-brand-text hover:underline"
                        >
                            Ver todos los roles y permisos
                        </Link>
                    </div>
                </section>
                <p className="flex gap-2.5 rounded-md border border-brand/30 bg-brand-soft px-4 py-3 text-[13px] text-brand-text">
                    <Info className="mt-0.5 size-4 shrink-0" aria-hidden />
                    Región y estado deben coincidir: el estado se elige entre
                    los de la región. Todo se puede cambiar después desde
                    Usuarios.
                </p>
            </aside>
        </div>
    );
}

/** A qué sindicatos entra la persona: son los únicos que ve en recibos, empresas y solicitudes. */
function SyndicateScope({
    syndicates,
    value,
    onChange,
}: {
    syndicates: { id: number; name: string }[];
    value: number[];
    onChange: (ids: number[]) => void;
}) {
    return (
        <fieldset className="grid gap-2 sm:col-span-2">
            <legend className="text-sm font-medium">Sindicatos</legend>
            <p className="text-xs text-ink-3">
                Solo verá estos sindicatos en recibos, empresas y solicitudes.
            </p>
            <div className="grid gap-2 sm:grid-cols-2">
                {syndicates.map((s) => (
                    <label
                        key={s.id}
                        className="flex items-center gap-2 text-sm"
                    >
                        <Checkbox
                            checked={value.includes(s.id)}
                            onCheckedChange={(on) =>
                                onChange(
                                    on
                                        ? [...value, s.id]
                                        : value.filter((id) => id !== s.id),
                                )
                            }
                        />
                        {s.name}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}
