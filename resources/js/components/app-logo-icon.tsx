import { usePage } from '@inertiajs/react';
import type { ImgHTMLAttributes } from 'react';

import { cn } from '@/lib/utils';

export default function AppLogoIcon({
    className,
    ...props
}: Omit<ImgHTMLAttributes<HTMLImageElement>, 'src' | 'alt'>) {
    const { brand } = usePage().props;

    return (
        <img
            src={`/${brand.logo}`}
            alt={brand.logo_alt}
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
