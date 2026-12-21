import { Form, Head } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { logout } from '@/routes';

/** Entró con cuentas pero aquí todavía no le asignan rol. */
export default function AccesoPendiente() {
    return (
        <AuthLayout
            title="Tu acceso está pendiente"
            description="Ya tienes cuenta, pero en este sistema aún no te asignan un rol. Avisa a administración; en cuanto lo hagan, vuelve a entrar."
        >
            <Head title="Acceso pendiente" />
            <Form {...logout.form()}>
                <Button variant="outline" className="h-12 w-full">
                    Salir
                </Button>
            </Form>
        </AuthLayout>
    );
}
