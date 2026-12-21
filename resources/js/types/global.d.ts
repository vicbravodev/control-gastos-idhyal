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
                modules: { syndicates: boolean; receipts: boolean };
                default_document_type: 'factura' | 'recibo';
                receipt_photos: boolean;
            };
            auth: Auth;
            flash?: { status?: string | null };
            [key: string]: unknown;
        };
    }
}
