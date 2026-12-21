<?php

namespace App\Models;

use App\Enums\Sat69bSituacion;
use Illuminate\Database\Eloquent\Model;

/**
 * Copia local de la lista 69-B del SAT; se reemplaza completa con `sat:sync-69b`.
 */
class Sat69bTaxpayer extends Model
{
    protected $table = 'sat_69b_taxpayers';

    protected $fillable = ['rfc', 'name', 'situation'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'situation' => Sat69bSituacion::class,
        ];
    }

    public static function situationFor(?string $rfc): ?Sat69bSituacion
    {
        if ($rfc === null || trim($rfc) === '') {
            return null;
        }

        return self::query()->where('rfc', mb_strtoupper(trim($rfc)))->first()?->situation;
    }
}
