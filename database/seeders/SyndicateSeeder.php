<?php

namespace Database\Seeders;

use App\Models\Syndicate;
use App\Support\Brand;
use Illuminate\Database\Seeder;

/** Sindicatos principales de CONASIM. Idempotente; el admin agrega los demás desde el catálogo. */
class SyndicateSeeder extends Seeder
{
    public const SYNDICATES = [
        ['name' => 'Confederación de Agrupaciones Sindicales Mexicanas', 'short_name' => 'CONASIM'],
        ['name' => 'Federación Nacional de Sindicatos Progresistas', 'short_name' => 'FENASIP'],
        ['name' => 'Federación de Sindicatos Libres', 'short_name' => 'FESIL'],
        ['name' => 'Sindicato Nacional de Comercio', 'short_name' => 'SNTERDPCGSCRM'],
    ];

    public function run(): void
    {
        if (! Brand::module('syndicates')) {
            return;
        }

        foreach (self::SYNDICATES as $syndicate) {
            Syndicate::query()->firstOrCreate(['name' => $syndicate['name']], $syndicate);
        }
    }
}
