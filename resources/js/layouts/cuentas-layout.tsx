import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

// Cuentas usa URLs fijas: Wayfinder se genera con las rutas de gastos.
const links = [
    { href: '/', label: 'Inicio', admin: false },
    { href: '/usuarios', label: 'Usuarios', admin: true },
    {
        href: '/settings/security',
        label: 'Contraseña y doble factor',
        admin: false,
    },
];

// Fortify manda claves en inglés; se traducen las que importan y se ocultan las demás.
const STATUS: Record<string, string | null> = {
    'two-factor-authentication-enabled': null,
    'two-factor-authentication-confirmed': 'Doble factor activado.',
    'two-factor-authentication-disabled': 'Doble factor desactivado.',
    'recovery-codes-generated': 'Se generaron códigos de recuperación nuevos.',
};

export default function CuentasLayout({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    const { auth, flash } = usePage().props;
    const path = typeof window === 'undefined' ? '' : window.location.pathname;
    const status =
        flash?.status && flash.status in STATUS
            ? STATUS[flash.status]
            : flash?.status;
    const user = auth.user as { name: string; is_admin?: boolean } | null;

    return (
        <div className="min-h-svh bg-background">
            <Head title={title} />
            <header className="border-b">
                <div className="mx-auto flex max-w-5xl flex-wrap items-center gap-x-6 gap-y-3 px-4 py-3">
                    <a href="/" className="shrink-0">
                        <AppLogoIcon className="h-8 w-auto" />
                    </a>
                    <nav className="flex flex-1 flex-wrap gap-1 text-sm">
                        {links
                            .filter((l) => !l.admin || user?.is_admin)
                            .map((l) => (
                                <a
                                    key={l.href}
                                    href={l.href}
                                    className={cn(
                                        'rounded-md px-3 py-1.5 text-muted-foreground hover:bg-muted hover:text-foreground',
                                        (path === l.href ||
                                            (l.href !== '/' &&
                                                path.startsWith(l.href))) &&
                                            'bg-muted text-foreground',
                                    )}
                                >
                                    {l.label}
                                </a>
                            ))}
                    </nav>
                    <div className="flex items-center gap-3 text-sm">
                        <span className="text-muted-foreground">
                            {user?.name}
                        </span>
                        <a
                            href="/salir"
                            className="underline-offset-4 hover:underline"
                        >
                            Salir
                        </a>
                    </div>
                </div>
            </header>
            <main className="mx-auto max-w-5xl space-y-6 px-4 py-8">
                {status && (
                    <p className="rounded-md border bg-muted/50 px-4 py-3 text-sm">
                        {status}
                    </p>
                )}
                {children}
            </main>
        </div>
    );
}
