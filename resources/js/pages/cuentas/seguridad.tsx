import { Form } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useState } from 'react';

import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useTwoFactorAuth } from '@/hooks/use-two-factor-auth';
import CuentasLayout, { Hoja } from '@/layouts/cuentas-layout';
import { disable, enable } from '@/routes/two-factor';

const passwordFields = [
    {
        name: 'current_password',
        label: 'Contraseña actual',
        auto: 'current-password',
    },
    { name: 'password', label: 'Nueva contraseña', auto: 'new-password' },
    {
        name: 'password_confirmation',
        label: 'Confirmar contraseña',
        auto: 'new-password',
    },
] as const;

export default function CuentasSeguridad({
    twoFactorEnabled,
}: {
    twoFactorEnabled: boolean;
}) {
    const twoFactor = useTwoFactorAuth();
    const [showSetupModal, setShowSetupModal] = useState(false);

    return (
        <CuentasLayout
            title="Seguridad"
            overline="Mi cuenta"
            description="Tu contraseña y tu doble factor valen para todos los sistemas a los que entras."
        >
            <div className="grid gap-6 lg:grid-cols-2">
                <Hoja
                    title="Contraseña"
                    description="Usa al menos 8 caracteres. No la compartas con nadie."
                >
                    <Form
                        {...SecurityController.update.form()}
                        options={{ preserveScroll: true }}
                        resetOnError
                        resetOnSuccess
                        className="space-y-4 sm:max-w-sm"
                    >
                        {({ errors, processing, recentlySuccessful }) => (
                            <>
                                {passwordFields.map((f) => (
                                    <div key={f.name} className="grid gap-2">
                                        <Label htmlFor={f.name}>
                                            {f.label}
                                        </Label>
                                        <PasswordInput
                                            id={f.name}
                                            name={f.name}
                                            autoComplete={f.auto}
                                        />
                                        <InputError message={errors[f.name]} />
                                    </div>
                                ))}
                                <div className="flex items-center gap-4">
                                    <Button disabled={processing}>
                                        Guardar contraseña
                                    </Button>
                                    {recentlySuccessful && (
                                        <p className="text-sm text-done-ink">
                                            Guardada
                                        </p>
                                    )}
                                </div>
                            </>
                        )}
                    </Form>
                </Hoja>

                <Hoja
                    title="Doble factor"
                    description="Además de la contraseña, un código de la app de tu teléfono. Obligatorio para administrar usuarios."
                    aside={
                        <span
                            className={
                                twoFactorEnabled
                                    ? 'inline-flex h-[22px] items-center rounded-xs bg-done-soft px-2 text-xs font-medium text-done-ink'
                                    : 'inline-flex h-[22px] items-center rounded-xs bg-pending-soft px-2 text-xs font-medium text-pending-ink'
                            }
                        >
                            {twoFactorEnabled ? 'Activado' : 'Desactivado'}
                        </span>
                    }
                >
                    <div className="space-y-4">
                        {twoFactorEnabled ? (
                            <>
                                <Form {...disable.form()}>
                                    {({ processing }) => (
                                        <Button
                                            variant="outline"
                                            className="text-danger-ink"
                                            disabled={processing}
                                        >
                                            Desactivar doble factor
                                        </Button>
                                    )}
                                </Form>
                                <TwoFactorRecoveryCodes
                                    recoveryCodesList={
                                        twoFactor.recoveryCodesList
                                    }
                                    fetchRecoveryCodes={
                                        twoFactor.fetchRecoveryCodes
                                    }
                                    errors={twoFactor.errors}
                                />
                            </>
                        ) : twoFactor.hasSetupData ? (
                            <Button onClick={() => setShowSetupModal(true)}>
                                <ShieldCheck />
                                Continuar configuración
                            </Button>
                        ) : (
                            <Form
                                {...enable.form()}
                                onSuccess={() => setShowSetupModal(true)}
                            >
                                {({ processing }) => (
                                    <Button disabled={processing}>
                                        Activar doble factor
                                    </Button>
                                )}
                            </Form>
                        )}
                        <TwoFactorSetupModal
                            isOpen={showSetupModal}
                            onClose={() => setShowSetupModal(false)}
                            requiresConfirmation
                            twoFactorEnabled={twoFactorEnabled}
                            qrCodeSvg={twoFactor.qrCodeSvg}
                            manualSetupKey={twoFactor.manualSetupKey}
                            clearSetupData={twoFactor.clearSetupData}
                            fetchSetupData={twoFactor.fetchSetupData}
                            errors={twoFactor.errors}
                        />
                    </div>
                </Hoja>
            </div>
        </CuentasLayout>
    );
}
