import { Upload } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';

import { cn } from '@/lib/utils';

/** Hoja de formulario del lienzo: título, "1 de 3" opcional y cuerpo. */
export function FormSheet({
    title,
    step,
    optional = false,
    children,
}: {
    title: string;
    step?: string;
    optional?: boolean;
    children: ReactNode;
}) {
    return (
        <section className="overflow-hidden rounded-md border border-line bg-sheet">
            <header className="flex items-center justify-between gap-3 border-b border-line px-5 py-3">
                <h2 className="t-h4">
                    {title}
                    {optional ? (
                        <span className="font-normal text-ink-3">
                            {' '}
                            (opcional)
                        </span>
                    ) : null}
                </h2>
                {step ? (
                    <span className="text-xs text-ink-3">{step}</span>
                ) : null}
            </header>
            <div className="flex flex-col gap-4 p-5">{children}</div>
        </section>
    );
}

/** Botones de una sola elección. Con `name` también manda el valor en un formulario nativo. */
export function Segmented({
    name,
    value,
    onChange,
    options,
    label,
}: {
    name?: string;
    value: string;
    onChange: (v: string) => void;
    options: { value: string; label: string }[];
    label: string;
}) {
    return (
        <div
            role="group"
            aria-label={label}
            className="inline-flex w-fit self-start justify-self-start rounded-md border border-line bg-sunken p-0.5"
        >
            {options.map((o) => (
                <button
                    key={o.value}
                    type="button"
                    aria-pressed={value === o.value}
                    onClick={() => onChange(o.value)}
                    className={cn(
                        'h-8 rounded-[5px] px-3 text-sm font-medium text-ink-2',
                        value === o.value && 'bg-sheet text-ink shadow-sm',
                    )}
                >
                    {o.label}
                </button>
            ))}
            {name ? <input type="hidden" name={name} value={value} /> : null}
        </div>
    );
}

/** Zona para soltar o elegir archivos; enseña los que quedaron elegidos. */
export function FileDrop({
    id,
    name,
    title,
    hint,
    accept,
    multiple = false,
    required = false,
    onFiles,
}: {
    id: string;
    name?: string;
    title: string;
    hint: string;
    accept: string;
    multiple?: boolean;
    required?: boolean;
    onFiles?: (files: File[]) => void;
}) {
    const [files, setFiles] = useState<File[]>([]);
    const [over, setOver] = useState(false);

    return (
        <div className="flex flex-col gap-2">
            <label
                htmlFor={id}
                onDragOver={() => setOver(true)}
                onDragLeave={() => setOver(false)}
                onDrop={() => setOver(false)}
                className={cn(
                    'relative flex cursor-pointer items-center gap-4 rounded-md border border-dashed border-line-strong bg-sunken px-4 py-5 text-sm text-ink-3 hover:border-brand',
                    over && 'border-brand bg-sheet',
                )}
            >
                <span className="grid size-10 shrink-0 place-items-center rounded-full bg-sheet text-ink-2">
                    <Upload className="size-5" />
                </span>
                <span className="flex flex-col gap-1">
                    <span className="font-medium text-ink">{title}</span>
                    <span className="text-xs">{hint}</span>
                </span>
                {/* El input cubre la zona para que también acepte archivos arrastrados. */}
                <input
                    id={id}
                    name={name}
                    type="file"
                    accept={accept}
                    multiple={multiple}
                    required={required}
                    className="absolute inset-0 cursor-pointer opacity-0"
                    onChange={(e) => {
                        const list = Array.from(e.target.files ?? []);
                        setFiles(list);
                        onFiles?.(list);
                    }}
                />
            </label>
            {files.length > 0 ? (
                <ul className="flex flex-col gap-1">
                    {files.map((f) => (
                        <li
                            key={f.name + f.size}
                            className="flex items-center justify-between rounded-md border border-line px-3 py-2 text-sm"
                        >
                            <span className="truncate font-medium">
                                {f.name}
                            </span>
                            <span className="shrink-0 text-xs text-ink-3">
                                {Math.max(1, Math.round(f.size / 1024))} KB
                            </span>
                        </li>
                    ))}
                </ul>
            ) : null}
        </div>
    );
}

/** Pone primero el tipo de comprobante con el que arranca cada empresa. */
export function documentOptions<T extends { value: string }>(
    first: string,
    options: T[],
): T[] {
    return [...options].sort(
        (a, b) => Number(b.value === first) - Number(a.value === first),
    );
}
