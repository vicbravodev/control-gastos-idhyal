@extends('pdf.layout')
@php use App\Support\DocumentFormat as F; @endphp

@section('doc-type', 'Recibo de pago')
@section('folio', $expenseRequest->folio ?? '#'.$expenseRequest->id)
@section('doc-title', 'Recibo de pago')
@section('doc-subtitle', 'Constancia de entrega de recursos al solicitante')

@section('content')
    <table class="hero"><tr>
        <td style="width: 46%;">
            <div class="overline">Monto pagado</div>
            <div class="amount-xl">{{ F::moneyHtml((int) $payment->amount_cents) }} <span class="currency">MXN</span></div>
        </td>
        <td class="side">
            <table class="facts">
                <tr><td class="k">Fecha de pago</td><td>{{ F::date($payment->paid_on) }}</td></tr>
                <tr><td class="k">Método</td><td>{{ $payment->payment_method->label() }}</td></tr>
                @if ($payment->transfer_reference)
                    <tr><td class="k">Referencia</td><td class="mono">{{ $payment->transfer_reference }}</td></tr>
                @endif
            </table>
        </td>
    </tr></table>

    <h2>Solicitud</h2>
    <table class="facts">
        <tr><td class="k">Solicitante</td><td>{{ $expenseRequest->user->name }}</td></tr>
        <tr><td class="k">Concepto</td><td>{{ $expenseRequest->conceptLabel() }}</td></tr>
        @if (filled($expenseRequest->concept_description))
            <tr><td class="k">Detalle</td><td>{{ $expenseRequest->concept_description }}</td></tr>
        @endif
        <tr><td class="k">Monto aprobado</td><td>{{ F::moneyHtml((int) ($expenseRequest->approved_amount_cents ?? $expenseRequest->requested_amount_cents)) }} MXN</td></tr>
        <tr><td class="k">Pago registrado por</td><td>{{ $payment->recordedBy->name }}</td></tr>
    </table>

    @if (count($cfdiSummaries) > 0)
        @php
            $sum = fn (string $k) => array_sum(array_column($cfdiSummaries, $k));
        @endphp
        <h2>Comprobantes fiscales (CFDI)</h2>
        <table class="ledger">
            <thead><tr>
                <th>Emisor y folio</th>
                <th>Fecha</th>
                <th class="num">Subtotal</th>
                <th class="num">IVA</th>
                <th class="num">Retenciones</th>
                <th class="num">Imp. locales</th>
                <th class="num">Total</th>
            </tr></thead>
            <tbody>
                @foreach ($cfdiSummaries as $s)
                    <tr>
                        <td>{{ $s['emisor'] }}<span class="sub mono">{{ \Illuminate\Support\Str::limit($s['folio'], 23) }}</span></td>
                        <td style="white-space: nowrap;">{{ $s['fecha'] ? F::date(\Illuminate\Support\Carbon::createFromFormat('d/m/Y', $s['fecha'])) : '—' }}</td>
                        <td class="num">{{ F::moneyHtml($s['subtotal_cents']) }}</td>
                        <td class="num">{{ F::moneyHtml($s['traslados_cents']) }}</td>
                        <td class="num">{{ F::moneyHtml($s['retenciones_cents']) }}</td>
                        <td class="num">{{ F::moneyHtml($s['locales_cents']) }}</td>
                        <td class="num"><b>{{ F::moneyHtml($s['total_cents']) }}</b></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2">Total comprobado</td>
                    <td class="num">{{ F::moneyHtml($sum('subtotal_cents')) }}</td>
                    <td class="num">{{ F::moneyHtml($sum('traslados_cents')) }}</td>
                    <td class="num">{{ F::moneyHtml($sum('retenciones_cents')) }}</td>
                    <td class="num">{{ F::moneyHtml($sum('locales_cents')) }}</td>
                    <td class="num">{{ F::moneyHtml($sum('total_cents')) }}</td>
                </tr>
                <tr class="rule"><td colspan="7"></td></tr>
            </tfoot>
        </table>
    @endif

    <table class="signatures"><tr>
        <td><div class="line">Entregó<br><span class="muted">{{ $payment->recordedBy->name }}</span></div></td>
        <td><div class="line">Recibió<br><span class="muted">{{ $expenseRequest->user->name }}</span></div></td>
    </tr></table>
@endsection
