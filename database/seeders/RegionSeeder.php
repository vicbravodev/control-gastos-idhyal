<?php

namespace Database\Seeders;

use App\Models\Region;
use App\Models\State;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Las 8 regiones de CONASIM y sus 32 estados, igual que en el informe mensual
 * (conasim/informes, RegionSeeder). Claves de estado ISO 3166-2:MX.
 *
 * Idempotente: no mueve de región un estado que ya existe ni lo renombra, así que
 * volver a correrlo no deshace lo que se haya cambiado desde Administración.
 * Un estado que ya existe con el mismo nombre y otra clave se deja como está.
 */
class RegionSeeder extends Seeder
{
    /** @var array<string, array{name: string, states: array<string, string>}> */
    public const REGIONS = [
        'NORESTE' => ['name' => 'Noreste', 'states' => [
            'COA' => 'Coahuila', 'DUR' => 'Durango', 'NLE' => 'Nuevo León', 'TAM' => 'Tamaulipas',
        ]],
        'NOROESTE' => ['name' => 'Noroeste', 'states' => [
            'BCN' => 'Baja California', 'BCS' => 'Baja California Sur', 'CHH' => 'Chihuahua', 'SON' => 'Sonora',
        ]],
        'SURESTE' => ['name' => 'Sureste', 'states' => [
            'CAM' => 'Campeche', 'COL' => 'Colima', 'CHP' => 'Chiapas', 'ROO' => 'Quintana Roo',
            'TAB' => 'Tabasco', 'VER' => 'Veracruz', 'YUC' => 'Yucatán',
        ]],
        'OCCIDENTE' => ['name' => 'Occidente', 'states' => [
            'AGU' => 'Aguascalientes', 'JAL' => 'Jalisco', 'NAY' => 'Nayarit', 'SIN' => 'Sinaloa',
        ]],
        'BAJIO' => ['name' => 'Bajío', 'states' => [
            'GUA' => 'Guanajuato', 'MIC' => 'Michoacán', 'QUE' => 'Querétaro',
        ]],
        'CENTRO_ORIENTE' => ['name' => 'Centro Oriente', 'states' => [
            'CMX' => 'Ciudad de México', 'GRO' => 'Guerrero', 'MEX' => 'Estado de México', 'MOR' => 'Morelos',
            'OAX' => 'Oaxaca', 'PUE' => 'Puebla', 'TLA' => 'Tlaxcala',
        ]],
        'HUASTECA' => ['name' => 'Huasteca', 'states' => [
            'HID' => 'Hidalgo', 'SLP' => 'San Luis Potosí', 'ZAC' => 'Zacatecas',
        ]],
        'CENTRO_PONIENTE' => ['name' => 'Centro Poniente', 'states' => []],
    ];

    public function run(): void
    {
        $existingNames = State::query()->pluck('name')->map(fn (string $name) => $this->normalize($name));

        foreach (self::REGIONS as $regionCode => $region) {
            $model = Region::query()->firstOrCreate(['code' => $regionCode], ['name' => $region['name']]);

            foreach ($region['states'] as $code => $name) {
                if (State::query()->where('code', $code)->exists() || $existingNames->contains($this->normalize($name))) {
                    continue;
                }

                State::query()->create(['code' => $code, 'name' => $name, 'region_id' => $model->id]);
            }
        }
    }

    private function normalize(string $name): string
    {
        return Str::lower(Str::ascii(trim($name)));
    }
}
