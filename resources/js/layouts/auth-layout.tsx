import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

/**
 * Acceso: panel de marca a la izquierda y la hoja con el formulario a la derecha.
 * En celular, la marca queda en una franja arriba.
 */
export default function AuthLayout({
    children,
    title,
    description,
    footer = '¿No puedes entrar? Pide ayuda a administración.',
}: {
    children: ReactNode;
    title: string;
    description: string;
    footer?: ReactNode;
}) {
    const { brand } = usePage().props;
    const comprobante =
        brand.default_document_type === 'factura'
            ? 'Sube el CFDI en XML y PDF; el sistema revisa los datos.'
            : 'Sube el recibo, la nota o la factura del gasto.';
    const steps = [
        ['Solicita', 'Pide el gasto o el reembolso y sigue quién lo tiene.'],
        ['Comprueba', comprobante],
        ['Cuadra', 'Contabilidad cierra la cuenta y queda el recibo.'],
    ];

    return (
        <div className="grid min-h-svh grid-rows-[auto_1fr] bg-paper lg:grid-cols-[560px_minmax(0,1fr)] lg:grid-rows-none">
            <aside className="flex flex-col border-t-4 border-brand-accent bg-brand-deep px-6 py-5 text-white lg:px-16 lg:py-14">
                <div className="flex items-center gap-4">
                    <span
                        className={cn(
                            'grid h-10 shrink-0 place-items-center overflow-hidden rounded-md bg-white lg:h-[72px]',
                            // Cuentas lleva los logos de todas las empresas.
                            brand.logos ? 'px-2' : 'w-10 lg:w-[72px]',
                        )}
                    >
                        <AppLogoIcon className="size-8 lg:size-16" />
                    </span>
                    <span>
                        <b className="block font-semibold lg:text-xl">
                            {brand.name}
                        </b>
                        <span className="block text-xs text-white/70 lg:text-sm">
                            Control de gastos
                        </span>
                    </span>
                </div>
                <div className="my-auto hidden py-12 lg:block">
                    <p className="text-[32px] leading-10 font-semibold">
                        Cada gasto, con su comprobante y su firma.
                    </p>
                    <ol className="mt-8 divide-y divide-white/15 border-y border-white/15">
                        {steps.map(([t, d], i) => (
                            <li key={t} className="flex gap-6 py-4">
                                <span className="font-mono text-sm text-brand-accent">
                                    0{i + 1}
                                </span>
                                <span>
                                    <b className="block text-sm font-semibold">
                                        {t}
                                    </b>
                                    <span className="text-[13px] text-white/70">
                                        {d}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ol>
                </div>
                <p className="hidden max-w-sm text-[13px] text-white/70 lg:block">
                    Acceso solo para personal de la empresa. Si todavía no
                    tienes cuenta, pídela a administración.
                </p>
            </aside>
            <main className="flex flex-col items-center px-4 py-8 lg:justify-center lg:px-10">
                <div className="w-full max-w-[416px]">
                    <div className="rounded-md border border-line bg-sheet px-6 py-7 sm:px-8 sm:py-9">
                        <span className="t-overline">Control de gastos</span>
                        <h1 className="t-h1 mt-1">{title}</h1>
                        <p className="mt-1 text-sm text-ink-3">{description}</p>
                        <div className="mt-6">{children}</div>
                    </div>
                    {footer ? (
                        <p className="mt-5 text-center text-[13px] text-ink-3">
                            {footer}
                        </p>
                    ) : null}
                </div>
            </main>
        </div>
    );
}
