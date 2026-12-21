import { Head } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

/** No se pudo entrar con cuentas. No se reintenta solo, para no rebotar sin fin. */
export default function CuentasError({
    message,
    signOutUrl,
}: {
    message: string;
    signOutUrl: string;
}) {
    return (
        <AuthLayout title="No se pudo entrar" description={message}>
            <Head title="No se pudo entrar" />
            <div className="flex flex-col gap-3">
                <Button asChild className="h-12 w-full">
                    <a href="/login">Intentar de nuevo</a>
                </Button>
                <Button asChild variant="outline" className="h-12 w-full">
                    <a href={signOutUrl}>Entrar con otra cuenta</a>
                </Button>
            </div>
        </AuthLayout>
    );
}
