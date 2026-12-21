import type { ChangeEvent } from 'react';

import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

export type TripValues = {
    trip_destination?: string | null;
    trip_starts_on?: string | null;
    trip_ends_on?: string | null;
    trip_purpose?: string | null;
};

/**
 * Datos del viaje que pide un concepto de viáticos: soportan la materialidad
 * (a dónde, cuándo y para qué) y luego se comparan con las fechas de los CFDI.
 */
export function TripFields({
    errors,
    defaults = {},
    values,
    onChange,
}: {
    errors: Partial<Record<keyof TripValues, string>>;
    /** Valores iniciales para un formulario sin estado (`<Form>`). */
    defaults?: TripValues;
    /** Con `values` y `onChange` los campos quedan controlados (`useForm`). */
    values?: TripValues;
    onChange?: (field: keyof TripValues, value: string) => void;
}) {
    const bind = (field: keyof TripValues) =>
        values && onChange
            ? {
                  name: field,
                  value: values[field] ?? '',
                  onChange: (
                      e: ChangeEvent<HTMLInputElement | HTMLTextAreaElement>,
                  ) => onChange(field, e.target.value),
              }
            : { name: field, defaultValue: defaults[field] ?? '' };

    return (
        <div className="flex flex-col gap-4 rounded-md border border-line bg-sunken p-4">
            <div>
                <p className="text-sm font-medium">Datos del viaje</p>
                <p className="text-xs text-ink-3">
                    Los viáticos piden a dónde vas, cuándo y para qué.
                    Contabilidad los usa para respaldar el gasto ante el SAT.
                </p>
            </div>
            <div className="grid gap-2">
                <Label htmlFor="trip_destination">Destino</Label>
                <Input
                    id="trip_destination"
                    required
                    maxLength={255}
                    {...bind('trip_destination')}
                    placeholder="Ciudad y estado"
                />
                <InputError message={errors.trip_destination} />
            </div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="trip_starts_on">Sales el</Label>
                    <Input
                        id="trip_starts_on"
                        type="date"
                        required
                        {...bind('trip_starts_on')}
                    />
                    <InputError message={errors.trip_starts_on} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="trip_ends_on">Regresas el</Label>
                    <Input
                        id="trip_ends_on"
                        type="date"
                        required
                        {...bind('trip_ends_on')}
                    />
                    <InputError message={errors.trip_ends_on} />
                </div>
            </div>
            <div className="grid gap-2">
                <Label htmlFor="trip_purpose">Motivo del viaje</Label>
                <Textarea
                    id="trip_purpose"
                    rows={2}
                    required
                    maxLength={500}
                    {...bind('trip_purpose')}
                    placeholder="Reunión, curso o actividad que vas a hacer"
                />
                <InputError message={errors.trip_purpose} />
            </div>
        </div>
    );
}
