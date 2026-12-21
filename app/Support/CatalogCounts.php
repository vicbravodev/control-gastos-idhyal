<?php

namespace App\Support;

use App\Models\Department;
use App\Models\Region;
use App\Models\State;

/** Conteos de las pestañas de "Catálogos de organización". */
class CatalogCounts
{
    /**
     * @return array{departments: int, regions: int, states: int}
     */
    public static function all(): array
    {
        return [
            'departments' => Department::query()->count(),
            'regions' => Region::query()->count(),
            'states' => State::query()->count(),
        ];
    }
}
