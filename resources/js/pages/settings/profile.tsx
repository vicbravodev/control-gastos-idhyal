import { Form, Link, usePage } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import SettingsLayout, { Hoja } from '@/layouts/settings/layout';
import { formatDate } from '@/lib/dates';
import { send } from '@/routes/verification';

type Company = {
    role: string | null;
    department: string | null;
    region: string | null;
    state: string | null;
    hire_date: string | null;
};

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]!.toUpperCase())
        .join('');
}

export default function Profile({
    mustVerifyEmail,
    status,
    company,
}: {
    mustVerifyEmail: boolean;
    status?: string;
    company: Company;
}) {
    const user = usePage().props.auth.user!;
    // Con cuentas, nombre y correo se cambian allá.
    const fromCuentas = Boolean(usePage().props.cuentas?.url);
    const companyRows: [string, string | null][] = [
        ['Rol', company.role],
        ['Área', company.department],
        [
            'Región',
            [company.region, company.state].filter(Boolean).join(' · ') || null,
        ],
        [
            'Fecha de ingreso',
            company.hire_date ? formatDate(company.hire_date) : null,
        ],
    ];

    return (
        <SettingsLayout
            title="Perfil"
            description="Tu nombre y el correo con el que entras."
        >
            <Form
                {...ProfileController.update.form()}
                options={{ preserveScroll: true }}
            >
                {({ processing, recentlySuccessful, errors }) => (
                    <Hoja
                        title="Información del perfil"
                        footer={
                            <>
                                {recentlySuccessful ? (
                                    <span className="text-sm text-done-ink">
                                        Guardado
                                    </span>
                                ) : null}
                                <Button
                                    disabled={processing}
                                    data-test="update-profile-button"
                                >
                                    Guardar
                                </Button>
                            </>
                        }
                    >
                        <div className="flex flex-col gap-5">
                            <div className="flex items-center gap-3">
                                <span className="grid size-12 shrink-0 place-items-center rounded-full bg-brand-soft font-semibold text-brand-text">
                                    {initials(user.name)}
                                </span>
                                <span>
                                    <b className="block font-semibold">
                                        {user.name}
                                    </b>
                                    <span className="text-[13px] text-ink-3">
                                        Así te ven en solicitudes, aprobaciones
                                        y recibos.
                                    </span>
                                </span>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid content-start gap-2">
                                    <Label htmlFor="name">Nombre</Label>
                                    <Input
                                        id="name"
                                        defaultValue={user.name}
                                        name="name"
                                        required
                                        readOnly={fromCuentas}
                                        autoComplete="name"
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid content-start gap-2">
                                    <Label htmlFor="gender">
                                        Género{' '}
                                        <span className="font-normal text-ink-3">
                                            (opcional)
                                        </span>
                                    </Label>
                                    <Select
                                        name="gender"
                                        defaultValue={
                                            (user.gender as string | null) ??
                                            undefined
                                        }
                                    >
                                        <SelectTrigger
                                            id="gender"
                                            data-test="profile-gender-trigger"
                                        >
                                            <SelectValue placeholder="Sin especificar" />
                                        </SelectTrigger>
                                        <SelectContent>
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
                                    <InputError message={errors.gender} />
                                </div>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    Correo electrónico
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    defaultValue={user.email}
                                    name="email"
                                    required
                                    readOnly={fromCuentas}
                                    autoComplete="username"
                                />
                                {fromCuentas && (
                                    <p className="text-xs text-ink-3">
                                        Nombre, correo y contraseña se cambian
                                        en tu cuenta, y valen para todos los
                                        sistemas.
                                    </p>
                                )}
                                <InputError message={errors.email} />
                                {mustVerifyEmail &&
                                user.email_verified_at === null ? (
                                    <p className="text-xs text-pending-ink">
                                        Este correo no está verificado.{' '}
                                        <Link
                                            href={send()}
                                            as="button"
                                            className="font-medium text-brand-text hover:underline"
                                        >
                                            Reenviar correo de verificación
                                        </Link>
                                    </p>
                                ) : null}
                                {status === 'verification-link-sent' ? (
                                    <p className="text-xs text-done-ink">
                                        Te mandamos un enlace nuevo a tu correo.
                                    </p>
                                ) : null}
                                <p className="text-xs text-ink-3">
                                    Con este correo entras y aquí llegan los
                                    avisos.
                                </p>
                            </div>
                        </div>
                    </Hoja>
                )}
            </Form>

            <Hoja
                title="Datos que lleva la empresa"
                aside={
                    <span className="inline-flex items-center gap-1.5 text-[13px] text-ink-3">
                        <Lock className="size-3.5" aria-hidden />
                        Solo lectura
                    </span>
                }
            >
                <dl className="divide-y divide-line text-sm">
                    {companyRows.map(([k, v]) => (
                        <div
                            key={k}
                            className="flex justify-between gap-4 py-2.5"
                        >
                            <dt className="text-ink-3">{k}</dt>
                            <dd className="text-right">{v ?? '—'}</dd>
                        </div>
                    ))}
                </dl>
                <p className="mt-3 text-[13px] text-ink-3">
                    Si algún dato está mal, pide a administración que lo
                    corrija.
                </p>
            </Hoja>
        </SettingsLayout>
    );
}
