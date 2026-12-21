// Components
import { Form, Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <AuthLayout
            title="Confirma tu correo"
            description="Te mandamos un enlace a tu correo. Ábrelo para activar tu cuenta."
        >
            <Head title="Confirmar correo" />

            {status === 'verification-link-sent' && (
                <div className="mb-5 rounded-sm bg-done-soft px-3 py-2 text-sm text-done-ink">
                    Te mandamos un enlace nuevo a tu correo.
                </div>
            )}

            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing }) => (
                    <>
                        <Button disabled={processing} className="h-12 w-full">
                            {processing && <Spinner />}
                            Mandar el enlace otra vez
                        </Button>

                        <TextLink
                            href={logout()}
                            className="mx-auto block text-sm"
                        >
                            Cerrar sesión
                        </TextLink>
                    </>
                )}
            </Form>
        </AuthLayout>
    );
}
