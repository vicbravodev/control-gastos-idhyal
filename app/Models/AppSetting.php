<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ajustes de la instancia que se cambian desde la app.
 */
class AppSetting extends Model
{
    public const OVER_CAP_TOLERANCE_PERCENT = 'over_cap_tolerance_percent';

    public const SETTLEMENT_REMINDER_DAYS = 'settlement_reminder_days';

    public const SETTLEMENT_REMINDER_REPEAT_DAYS = 'settlement_reminder_repeat_days';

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

    /**
     * Días (desde que quedó el saldo pendiente) en que sale el recordatorio: 3, 7 y 14.
     *
     * @return list<int>
     */
    public static function settlementReminderDays(): array
    {
        $days = array_map('intval', array_filter(explode(',', (string) static::get(self::SETTLEMENT_REMINDER_DAYS, '3,7,14'))));
        $days = array_values(array_unique(array_filter($days, fn (int $d): bool => $d > 0)));
        sort($days);

        return $days;
    }

    /**
     * Después del último día, cada cuántos días se repite. 0 = no se repite.
     */
    public static function settlementReminderRepeatDays(): int
    {
        return max(0, (int) static::get(self::SETTLEMENT_REMINDER_REPEAT_DAYS, '7'));
    }

    public static function isSettlementReminderDay(int $daysPending): bool
    {
        $days = static::settlementReminderDays();
        if (in_array($daysPending, $days, true)) {
            return true;
        }

        $last = $days === [] ? 0 : max($days);
        $repeat = static::settlementReminderRepeatDays();

        return $repeat > 0 && $daysPending > $last && ($daysPending - $last) % $repeat === 0;
    }
}
