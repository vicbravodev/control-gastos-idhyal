import { usePage } from '@inertiajs/react';
import type { ImgHTMLAttributes } from 'react';

import { cn } from '@/lib/utils';

type Props = Omit<ImgHTMLAttributes<HTMLImageElement>, 'src' | 'alt'>;

function Logo({
    src,
    alt,
    className,
    ...props
}: Props & { src: string; alt: string }) {
    return (
        <img
            src={`/${src}`}
            alt={alt}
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
    );
}

export default function AppLogoIcon(props: Props) {
    const { brand } = usePage().props;

    // En cuentas la pantalla es neutra: van los logos de todas las empresas.
    if (brand.logos) {
        return (
            <span className="inline-flex items-center gap-4">
                {brand.logos.map(({ logo, logo_alt }) => (
                    <Logo key={logo} src={logo} alt={logo_alt} {...props} />
                ))}
            </span>
        );
    }

    return <Logo src={brand.logo} alt={brand.logo_alt} {...props} />;
}
