<?php

namespace App\Services\Sat;

use App\Enums\Sat69bSituacion;
use App\Models\Sat69bTaxpayer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Descarga el listado completo del artículo 69-B (CSV público del SAT) y reemplaza la copia local.
 */
final class Sat69bListImporter
{
    /**
     * @return int Contribuyentes guardados.
     *
     * @throws RuntimeException si no se pudo descargar o el archivo no parece el listado.
     */
    public function syncFromSat(): int
    {
        try {
            $response = Http::timeout(120)->get((string) config('expense_reports.sat.list_69b_url'));
        } catch (ConnectionException $e) {
            throw new RuntimeException('No se pudo descargar la lista 69-B: '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful()) {
            throw new RuntimeException('El SAT respondió con HTTP '.$response->status().' al descargar la lista 69-B.');
        }

        return $this->import($response->body());
    }

    /**
     * @throws RuntimeException
     */
    public function import(string $csv): int
    {
        $rows = $this->parse($csv);
        $minRows = (int) config('expense_reports.sat.list_69b_min_rows');

        if (count($rows) < $minRows) {
            throw new RuntimeException(sprintf(
                'La lista 69-B trae %d contribuyentes y se esperaban al menos %d; no se reemplazó la copia local.',
                count($rows),
                $minRows,
            ));
        }

        DB::transaction(function () use ($rows): void {
            Sat69bTaxpayer::query()->delete();

            $now = now();
            foreach (array_chunk(array_values($rows), 500) as $chunk) {
                Sat69bTaxpayer::query()->insert(array_map(fn (array $row): array => [
                    'rfc' => $row['rfc'],
                    'name' => $row['name'],
                    'situation' => $row['situation']->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }
        });

        return count($rows);
    }

    /**
     * El archivo trae renglones de encabezado antes de la tabla; se busca la fila de títulos
     * (la que tiene "RFC") y se leen las columnas por nombre.
     *
     * @return array<string, array{rfc: string, name: ?string, situation: Sat69bSituacion}>
     */
    public function parse(string $csv): array
    {
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;

        $rfcColumn = null;
        $nameColumn = null;
        $situationColumn = null;
        $rows = [];

        foreach (preg_split('/\r\n|\n|\r/', $csv) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }

            $cells = array_map('trim', str_getcsv($line, ',', '"', ''));

            if ($rfcColumn === null) {
                foreach ($cells as $index => $cell) {
                    $title = mb_strtolower($cell);
                    if ($title === 'rfc') {
                        $rfcColumn = $index;
                    } elseif (str_starts_with($title, 'nombre')) {
                        $nameColumn ??= $index;
                    } elseif (str_starts_with($title, 'situaci')) {
                        $situationColumn = $index;
                    }
                }

                if ($rfcColumn !== null && $situationColumn === null) {
                    throw new RuntimeException('La lista 69-B no tiene la columna de situación del contribuyente.');
                }

                continue;
            }

            $rfc = mb_strtoupper($cells[$rfcColumn] ?? '');
            $situation = Sat69bSituacion::fromSatText($cells[$situationColumn] ?? '');
            if ($rfc === '' || mb_strlen($rfc) > 13 || $situation === null) {
                continue;
            }

            $name = $nameColumn !== null ? ($cells[$nameColumn] ?? null) : null;

            // Un RFC puede repetirse; se queda la última situación publicada.
            $rows[$rfc] = [
                'rfc' => $rfc,
                'name' => $name !== null && $name !== '' ? mb_substr($name, 0, 255) : null,
                'situation' => $situation,
            ];
        }

        return $rows;
    }
}
