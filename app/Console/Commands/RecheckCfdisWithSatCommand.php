<?php

namespace App\Console\Commands;

use App\Services\Sat\CfdiSatVerifier;
use App\Services\Sat\ExpenseReportSatRechecker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sat:recheck-cfdis {--pending : Solo las facturas que aún no se han podido consultar}')]
#[Description('Volver a consultar en el SAT las facturas comprobadas y avisar a contabilidad si alguna cambió.')]
class RecheckCfdisWithSatCommand extends Command
{
    public function handle(ExpenseReportSatRechecker $rechecker): int
    {
        if (! CfdiSatVerifier::enabled()) {
            $this->info(__('La verificación con el SAT está apagada en esta instancia.'));

            return self::SUCCESS;
        }

        $result = $rechecker->recheck((bool) $this->option('pending'));

        $this->info(__('Facturas revisadas: :checked. Alertas enviadas: :alerts.', [
            'checked' => (string) $result['checked'],
            'alerts' => (string) $result['alerts'],
        ]));

        return self::SUCCESS;
    }
}
