import { ArrowUpRight } from 'lucide-react';

import Heading from '@/components/heading';
import CuentasLayout from '@/layouts/cuentas-layout';

export default function CuentasInicio({
    sistemas,
}: {
    sistemas: { nombre: string; url: string }[];
}) {
    return (
        <CuentasLayout title="Tu cuenta">
            <Heading
                title="Tu cuenta"
                description="Con esta misma contraseña entras a estos sistemas."
            />
            {sistemas.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Todavía no tienes acceso a ningún sistema. Pídelo a quien
                    administra los usuarios.
                </p>
            ) : (
                <ul className="grid gap-3 sm:grid-cols-2">
                    {sistemas.map((s) => (
                        <li key={s.url}>
                            <a
                                href={s.url}
                                className="flex items-center justify-between rounded-lg border px-4 py-3 hover:bg-muted/50"
                            >
                                <span className="font-medium">{s.nombre}</span>
                                <ArrowUpRight className="size-4 text-muted-foreground" />
                            </a>
                        </li>
                    ))}
                </ul>
            )}
        </CuentasLayout>
    );
}
