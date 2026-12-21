<?php

namespace App\Console\Commands;

use App\Services\Sat\CfdiSatVerifier;
use App\Services\Sat\Sat69bListImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('sat:sync-69b')]
#[Description('Descargar la lista 69-B del SAT (emisores de operaciones inexistentes) y reemplazar la copia local.')]
class SyncSat69bListCommand extends Command
{
    public function handle(Sat69bListImporter $importer): int
    {
        if (! CfdiSatVerifier::enabled()) {
            $this->info(__('La verificación con el SAT está apagada en esta instancia.'));

            return self::SUCCESS;
        }

        try {
            $count = $importer->syncFromSat();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(__('Lista 69-B actualizada: :count contribuyentes.', ['count' => (string) $count]));

        return self::SUCCESS;
    }
}
