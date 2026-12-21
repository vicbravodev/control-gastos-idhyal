<?php

namespace App\Services\Materiality;

use App\Models\ExpenseConcept;
use Illuminate\Http\Request;

/**
 * Datos del viaje que se piden al solicitar con un concepto de viáticos
 * (destino, fechas y motivo): ligan cada factura a un viaje real.
 */
final class TripDetails
{
    public static function requiredFor(mixed $conceptId): bool
    {
        if (! ExpenseEvidenceRequirements::enabled() || ! is_numeric($conceptId)) {
            return false;
        }

        return ExpenseConcept::query()->find((int) $conceptId)?->evidence_profile->requiresTrip() ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public static function rules(mixed $conceptId): array
    {
        $required = self::requiredFor($conceptId) ? 'required' : 'nullable';

        return [
            'trip_destination' => [$required, 'string', 'max:255'],
            'trip_starts_on' => [$required, 'date'],
            'trip_ends_on' => [$required, 'date', 'after_or_equal:trip_starts_on'],
            'trip_purpose' => [$required, 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'trip_destination.required' => __('Indica el destino del viaje.'),
            'trip_starts_on.required' => __('Indica cuándo empieza el viaje.'),
            'trip_ends_on.required' => __('Indica cuándo termina el viaje.'),
            'trip_ends_on.after_or_equal' => __('El regreso no puede ser antes de la salida.'),
            'trip_purpose.required' => __('Indica el motivo o evento del viaje.'),
        ];
    }

    /**
     * Atributos para guardar en la solicitud; vacíos si el concepto no es de viáticos.
     *
     * @return array{trip_destination: ?string, trip_starts_on: ?string, trip_ends_on: ?string, trip_purpose: ?string}
     */
    public static function attributes(Request $request): array
    {
        $keep = self::requiredFor($request->input('expense_concept_id'));
        $value = fn (string $key): ?string => $keep && $request->filled($key) ? trim($request->string($key)->toString()) : null;

        return [
            'trip_destination' => $value('trip_destination'),
            'trip_starts_on' => $value('trip_starts_on'),
            'trip_ends_on' => $value('trip_ends_on'),
            'trip_purpose' => $value('trip_purpose'),
        ];
    }
}
