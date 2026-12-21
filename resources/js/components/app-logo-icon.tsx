import { usePage } from '@inertiajs/react';
import type { ImgHTMLAttributes } from 'react';

import { cn } from '@/lib/utils';

export default function AppLogoIcon({
    className,
    ...props
}: Omit<ImgHTMLAttributes<HTMLImageElement>, 'src' | 'alt'>) {
    const { brand } = usePage().props;
    // En cuentas la pantalla es neutra: van los logos de todas las empresas.
    const logos = brand.logos ?? [
        { logo: brand.logo, logo_alt: brand.logo_alt },
    ];

    return (
        <span className="inline-flex items-center gap-4">
            {logos.map(({ logo, logo_alt }) => (
                <img
                    key={logo}
                    src={`/${logo}`}
                    alt={logo_alt}
                    width={180}
                    height={180}
                    decoding="async"
                    draggable={false}
                    className={cn(
                        'object-contain [image-rendering:-webkit-optimize-contrast]',
                        className,
                    )}
                    {...props}
                />
            ))}
        </span>
    );
}
