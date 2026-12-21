<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ajustes de la instancia que se cambian desde la app.
 */
class AppSetting extends Model
{
    public const OVER_CAP_TOLERANCE_PERCENT = 'over_cap_tolerance_percent';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::query()->find($key)?->value ?? $default;
    }

    public static function put(string $key, string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function overCapTolerancePercent(): float
    {
        return (float) static::get(self::OVER_CAP_TOLERANCE_PERCENT, '0');
    }

    /**
     * Cuánto puede pasarse lo comprobado de lo aprobado sin pedir otra aprobación.
     */
    public static function overCapToleranceCents(int $approvedCents): int
    {
        return (int) floor($approvedCents * static::overCapTolerancePercent() / 100);
    }
}
