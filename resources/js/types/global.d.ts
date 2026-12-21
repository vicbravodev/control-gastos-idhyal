import type { Auth } from '@/types/auth';

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            brand: {
                key: string;
                name: string;
                logo: string;
                logo_alt: string;
                /** Solo en cuentas: los logos de todas las empresas. */
                logos?: { logo: string; logo_alt: string }[];
                modules: {
                    syndicates: boolean;
                    receipts: boolean;
                    sales: boolean;
                };
                default_document_type: 'factura' | 'recibo';
                receipt_photos: boolean;
                requires_expense_evidence: boolean;
            };
            auth: Auth;
            /** Con cuentas encendido, su dirección: nombre, correo, contraseña y altas se manejan allá. */
            cuentas?: { url: string | null };
            flash?: { status?: string | null };
            [key: string]: unknown;
        };
    }
}
