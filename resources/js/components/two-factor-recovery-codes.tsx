import { Form } from '@inertiajs/react';
import { Eye, EyeOff, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import AlertError from '@/components/alert-error';
import { Button } from '@/components/ui/button';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

type Props = {
    recoveryCodesList: string[];
    fetchRecoveryCodes: () => Promise<void>;
    errors: string[];
};

export default function TwoFactorRecoveryCodes({
    recoveryCodesList,
    fetchRecoveryCodes,
    errors,
}: Props) {
    const [codesAreVisible, setCodesAreVisible] = useState<boolean>(false);
    const codesSectionRef = useRef<HTMLDivElement | null>(null);
    const canRegenerateCodes = recoveryCodesList.length > 0 && codesAreVisible;

    const toggleCodesVisibility = useCallback(async () => {
        if (!codesAreVisible && !recoveryCodesList.length) {
            await fetchRecoveryCodes();
        }

        setCodesAreVisible(!codesAreVisible);

        if (!codesAreVisible) {
            setTimeout(() => {
                codesSectionRef.current?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'nearest',
                });
            });
        }
    }, [codesAreVisible, recoveryCodesList.length, fetchRecoveryCodes]);

    useEffect(() => {
        if (!recoveryCodesList.length) {
            fetchRecoveryCodes();
        }
    }, [recoveryCodesList.length, fetchRecoveryCodes]);

    const RecoveryCodeIconComponent = codesAreVisible ? EyeOff : Eye;

    return (
        <div className="mt-5 flex flex-col gap-3">
            <div>
                <h3 className="font-semibold">Códigos de recuperación</h3>
                <p className="text-[13px] text-ink-3">
                    Sirven para entrar si pierdes tu teléfono. Cada uno funciona
                    una sola vez; guárdalos en un lugar seguro.
                </p>
            </div>
            <div className="flex flex-wrap gap-2 select-none">
                <Button
                    type="button"
                    variant="outline"
                    onClick={toggleCodesVisibility}
                    aria-expanded={codesAreVisible}
                    aria-controls="recovery-codes-section"
                >
                    <RecoveryCodeIconComponent aria-hidden="true" />
                    {codesAreVisible ? 'Ocultar' : 'Ver códigos'}
                </Button>
                {canRegenerateCodes && (
                    <Form
                        {...regenerateRecoveryCodes.form()}
                        options={{ preserveScroll: true }}
                        onSuccess={fetchRecoveryCodes}
                    >
                        {({ processing }) => (
                            <Button
                                variant="outline"
                                type="submit"
                                disabled={processing}
                                aria-describedby="regenerate-warning"
                            >
                                <RefreshCw /> Regenerar códigos
                            </Button>
                        )}
                    </Form>
                )}
            </div>
            {codesAreVisible ? (
                <div
                    id="recovery-codes-section"
                    className="flex flex-col gap-2"
                >
                    {errors?.length ? (
                        <AlertError errors={errors} />
                    ) : (
                        <>
                            <div
                                ref={codesSectionRef}
                                className="grid grid-cols-2 gap-x-6 gap-y-1.5 rounded-sm bg-sunken px-4 py-3 font-mono text-sm sm:grid-cols-4"
                                role="list"
                                aria-label="Códigos de recuperación"
                            >
                                {recoveryCodesList.map((code) => (
                                    <span
                                        key={code}
                                        role="listitem"
                                        className="select-text"
                                    >
                                        {code}
                                    </span>
                                ))}
                            </div>
                            <p
                                id="regenerate-warning"
                                className="text-xs text-ink-3"
                            >
                                Al regenerarlos, los anteriores dejan de servir.
                            </p>
                        </>
                    )}
                </div>
            ) : null}
        </div>
    );
}
