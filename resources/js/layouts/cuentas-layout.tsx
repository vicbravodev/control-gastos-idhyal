import { Head, usePage } from '@inertiajs/react';
import { CheckCircle2, ChevronDown, KeyRound, LogOut } from 'lucide-react';
import type { ReactNode } from 'react';

import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useInitials } from '@/hooks/use-initials';

// Cuentas usa URLs fijas: Wayfinder se genera con las rutas de gastos.
const links = [
    { href: '/', label: 'Mis sistemas', admin: false },
    { href: '/usuarios', label: 'Usuarios', admin: true },
    { href: '/settings/security', label: 'Seguridad', admin: false },
];

// Fortify manda claves en inglés; se traducen las que importan y se ocultan las demás.
const STATUS: Record<string, string | null> = {
    'two-factor-authentication-enabled': null,
    'two-factor-authentication-confirmed': 'Doble factor activado.',
    'two-factor-authentication-disabled': 'Doble factor desactivado.',
    'recovery-codes-generated': 'Se generaron códigos de recuperación nuevos.',
};

const isOn = (href: string, path: string) =>
    path === href || (href !== '/' && path.startsWith(href));

/** Logos de todas las empresas, cada uno en su ficha blanca (la barra es oscura). */
function Logos({ size = 'size-7' }: { size?: string }) {
    const { brand } = usePage().props;
    const logos = brand.logos ?? [
        { logo: brand.logo, logo_alt: brand.logo_alt },
    ];

    return (
        <span className="flex items-center -space-x-1.5">
            {logos.map((l) => (
                <span
                    key={l.logo}
                    className="grid size-8 shrink-0 place-items-center overflow-hidden rounded-md bg-white ring-2 ring-brand-deep"
                >
                    <img
                        src={`/${l.logo}`}
                        alt={l.logo_alt}
                        className={`${size} object-contain`}
                        draggable={false}
                    />
                </span>
            ))}
        </span>
    );
}

/**
 * Marco de cuentas con el mismo lenguaje que gastos: barra oscura arriba, papel abajo y
 * encabezado de página con sobretítulo. La marca es neutra: los logos de todas las empresas.
 */
export default function CuentasLayout({
    title,
    overline,
    description,
    actions,
    back,
    children,
}: {
    title: string;
    overline?: string;
    description?: ReactNode;
    actions?: ReactNode;
    back?: { href: string; label: string };
    children: ReactNode;
}) {
    const { auth, flash } = usePage().props;
    const initials = useInitials();
    const path = typeof window === 'undefined' ? '' : window.location.pathname;
    const status =
        flash?.status && flash.status in STATUS
            ? STATUS[flash.status]
            : flash?.status;
    const user = auth.user as {
        name: string;
        email: string;
        is_admin?: boolean;
    } | null;
    const visible = links.filter((l) => !l.admin || user?.is_admin);

    return (
        <div className="flex min-h-svh flex-col bg-paper text-ink">
            <Head title={title} />
            <a
                href="#contenido"
                className="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded-sm focus:bg-sheet focus:px-3 focus:py-2"
            >
                Saltar al contenido
            </a>

            <header className="sticky top-0 z-40 bg-brand-deep text-white">
                <div className="mx-auto flex min-h-14 w-full max-w-[1240px] items-stretch gap-6 px-4 lg:px-6">
                    <a href="/" className="flex items-center gap-3 py-2">
                        <Logos />
                        <span className="hidden sm:block">
                            <b className="block text-sm leading-4 font-semibold">
                                Cuentas
                            </b>
                            <span className="block text-[11px] leading-[14px] text-white/70">
                                Acceso único
                            </span>
                        </span>
                    </a>

                    <nav
                        aria-label="Principal"
                        className="hidden flex-1 items-stretch gap-0.5 md:flex"
                    >
                        {visible.map((l) => (
                            <a
                                key={l.href}
                                href={l.href}
                                aria-current={
                                    isOn(l.href, path) ? 'page' : undefined
                                }
                                className="flex min-h-14 items-center border-y-[3px] border-transparent px-3 font-medium text-white/80 hover:bg-white/5 hover:text-white aria-[current=page]:border-b-brand-accent aria-[current=page]:text-white"
                            >
                                {l.label}
                            </a>
                        ))}
                    </nav>

                    {user ? (
                        <div className="ms-auto flex items-center">
                            <DropdownMenu>
                                <DropdownMenuTrigger className="flex items-center gap-2 rounded-sm py-1 pr-2 pl-1 text-left text-white hover:bg-white/10">
                                    <span className="grid size-7 place-items-center rounded-full bg-white/15 text-[11px] font-semibold">
                                        {initials(user.name)}
                                    </span>
                                    <span className="hidden leading-4 sm:block">
                                        <span className="block text-[13px] font-medium">
                                            {user.name}
                                        </span>
                                        <small className="block text-[11px] leading-[14px] text-white/70">
                                            {user.is_admin
                                                ? 'Administra usuarios'
                                                : 'Mi cuenta'}
                                        </small>
                                    </span>
                                    <ChevronDown
                                        className="size-4 text-white/70"
                                        aria-hidden
                                    />
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    className="w-60"
                                >
                                    <DropdownMenuLabel className="font-normal">
                                        <span className="block text-sm font-medium">
                                            {user.name}
                                        </span>
                                        <span className="block truncate text-xs text-ink-3">
                                            {user.email}
                                        </span>
                                    </DropdownMenuLabel>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem asChild>
                                        <a
                                            href="/settings/security"
                                            className="flex w-full items-center gap-2"
                                        >
                                            <KeyRound
                                                className="size-4"
                                                aria-hidden
                                            />
                                            Contraseña y doble factor
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem asChild>
                                        <a
                                            href="/salir"
                                            className="flex w-full items-center gap-2 text-danger-ink"
                                        >
                                            <LogOut
                                                className="size-4"
                                                aria-hidden
                                            />
                                            Cerrar sesión
                                        </a>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    ) : null}
                </div>
            </header>

            {/* En celular la navegación va en pestañas bajo la barra. */}
            <nav
                aria-label="Secciones"
                className="flex gap-1 overflow-x-auto border-b border-line bg-sheet px-3 md:hidden"
            >
                {visible.map((l) => (
                    <a
                        key={l.href}
                        href={l.href}
                        aria-current={isOn(l.href, path) ? 'page' : undefined}
                        className="-mb-px flex min-h-11 items-center border-b-2 border-transparent px-3 font-medium whitespace-nowrap text-ink-3 aria-[current=page]:border-brand aria-[current=page]:text-ink"
                    >
                        {l.label}
                    </a>
                ))}
            </nav>

            <main
                id="contenido"
                className="mx-auto flex w-full max-w-[1240px] flex-1 flex-col gap-6 px-4 py-6 sm:px-6 lg:py-8"
            >
                {back ? (
                    <nav
                        aria-label="Migas"
                        className="-mb-3 text-[13px] text-ink-3"
                    >
                        <a
                            href={back.href}
                            className="hover:text-ink hover:underline"
                        >
                            {back.label}
                        </a>
                        <span className="px-1.5">›</span>
                        <span className="text-ink-2">{title}</span>
                    </nav>
                ) : null}

                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex min-w-0 flex-col gap-1">
                        {overline ? (
                            <span className="t-overline">{overline}</span>
                        ) : null}
                        <h1 className="t-h1">{title}</h1>
                        {description ? (
                            <p className="max-w-2xl text-ink-3">
                                {description}
                            </p>
                        ) : null}
                    </div>
                    {actions ? (
                        <div className="flex flex-wrap gap-2">{actions}</div>
                    ) : null}
                </div>

                {status ? (
                    <div
                        role="status"
                        className="flex items-start gap-2.5 rounded-md border border-done-soft bg-done-soft px-4 py-3 text-sm text-done-ink"
                    >
                        <CheckCircle2
                            className="mt-0.5 size-4 shrink-0"
                            aria-hidden
                        />
                        {status}
                    </div>
                ) : null}

                {children}
            </main>

            <footer className="border-t border-line py-4 text-center text-[12px] text-ink-3">
                Una sola contraseña para todos los sistemas de la empresa.
            </footer>
        </div>
    );
}

/** Hoja blanca con título, como en gastos. */
export function Hoja({
    title,
    description,
    aside,
    footer,
    children,
    className = '',
}: {
    title: ReactNode;
    description?: ReactNode;
    aside?: ReactNode;
    footer?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={`overflow-hidden rounded-md border border-line bg-sheet ${className}`}
        >
            <div className="flex flex-wrap items-start justify-between gap-2 border-b border-line px-5 py-3.5">
                <div className="min-w-0">
                    <h2 className="t-h4">{title}</h2>
                    {description ? (
                        <p className="mt-0.5 text-[13px] text-ink-3">
                            {description}
                        </p>
                    ) : null}
                </div>
                {aside}
            </div>
            <div className="p-5">{children}</div>
            {footer ? (
                <div className="flex flex-wrap items-center justify-end gap-3 border-t border-line bg-sunken px-5 py-3">
                    {footer}
                </div>
            ) : null}
        </section>
    );
}
