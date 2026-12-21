import { usePage } from '@inertiajs/react';
import { ArrowUpRight, KeyRound, ShieldAlert, ShieldCheck } from 'lucide-react';

import { Button } from '@/components/ui/button';
import CuentasLayout, { Hoja } from '@/layouts/cuentas-layout';

type Sistema = { nombre: string; url: string; logo?: string | null };

export default function CuentasInicio({
    sistemas,
    dos_factores = false,
}: {
    sistemas: Sistema[];
    dos_factores?: boolean;
}) {
    const user = usePage().props.auth.user as { name: string } | null;
    const nombre = user?.name.split(/\s+/)[0] ?? '';

    return (
        <CuentasLayout
            title={nombre ? `Hola, ${nombre}` : 'Tu cuenta'}
            overline="Mis sistemas"
            description="Con esta misma contraseña entras a todos tus sistemas. Elige a cuál ir."
        >
            {sistemas.length === 0 ? (
                <Hoja title="Aún no tienes sistemas">
                    <p className="text-sm text-ink-2">
                        Tu cuenta existe, pero todavía no tienes acceso a ningún
                        sistema. Pídelo a quien administra los usuarios de tu
                        empresa.
                    </p>
                </Hoja>
            ) : (
                <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {sistemas.map((s) => (
                        <li key={s.url}>
                            <a
                                href={s.url}
                                className="group flex h-full flex-col gap-5 rounded-md border border-line bg-sheet p-5 transition-colors hover:border-brand hover:shadow-sm"
                            >
                                <div className="flex items-start justify-between">
                                    <span className="grid size-14 place-items-center overflow-hidden rounded-md border border-line bg-white">
                                        {s.logo ? (
                                            <img
                                                src={`/${s.logo}`}
                                                alt=""
                                                className="size-11 object-contain"
                                            />
                                        ) : (
                                            <span className="t-h3">
                                                {s.nombre.slice(0, 2)}
                                            </span>
                                        )}
                                    </span>
                                    <ArrowUpRight
                                        className="size-5 text-ink-3 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-brand-text"
                                        aria-hidden
                                    />
                                </div>
                                <div>
                                    <span className="t-overline">
                                        Control de gastos
                                    </span>
                                    <span className="t-h3 block">
                                        {s.nombre}
                                    </span>
                                    <span className="mt-1 block text-[13px] text-ink-3">
                                        {new URL(s.url).host}
                                    </span>
                                </div>
                            </a>
                        </li>
                    ))}
                </ul>
            )}

            <Hoja title="Seguridad de tu cuenta">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center">
                    <span
                        className={
                            dos_factores
                                ? 'grid size-10 shrink-0 place-items-center rounded-full bg-done-soft text-done-ink'
                                : 'grid size-10 shrink-0 place-items-center rounded-full bg-pending-soft text-pending-ink'
                        }
                    >
                        {dos_factores ? (
                            <ShieldCheck className="size-5" aria-hidden />
                        ) : (
                            <ShieldAlert className="size-5" aria-hidden />
                        )}
                    </span>
                    <p className="flex-1 text-sm text-ink-2">
                        {dos_factores
                            ? 'Tienes el doble factor activado: además de la contraseña, se te pide un código de tu teléfono.'
                            : 'Activa el doble factor para que nadie entre con solo tu contraseña. Toma un minuto.'}
                    </p>
                    <Button variant="outline" asChild>
                        <a href="/settings/security">
                            <KeyRound />
                            {dos_factores
                                ? 'Contraseña y doble factor'
                                : 'Activar doble factor'}
                        </a>
                    </Button>
                </div>
            </Hoja>
        </CuentasLayout>
    );
}
