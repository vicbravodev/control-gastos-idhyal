@extends('pdf.layout')
@php use App\Support\DocumentFormat as F; @endphp

@section('doc-type', 'Expediente de venta')
@section('folio', 'SERV-'.$service->id)
@section('doc-title', 'Expediente de materialidad de una venta')
@section('doc-subtitle', 'Facturas emitidas por el servicio y la evidencia del acuerdo, la entrega y el cobro')

@section('content')
    @php
        $total = (int) collect($invoices)->sum('total_cents');
        $collected = (int) collect($invoices)->sum(fn ($i) => $i['collected_amount_cents'] ?? 0);
    @endphp
    <table class="hero"><tr>
        <td style="width: 46%;">
            <div class="overline">Total facturado</div>
            <div class="amount-xl">{{ F::moneyHtml($total) }} <span class="currency">MXN</span></div>
        </td>
        <td class="side">
            <table class="facts">
                <tr><td class="k">Cobrado</td><td>{{ F::moneyHtml($collected) }} MXN</td></tr>
                <tr><td class="k">Facturas</td><td>{{ count($invoices) }}</td></tr>
                <tr><td class="k">Generado</td><td>{{ F::dateTime($generatedAt) }}</td></tr>
            </table>
        </td>
    </tr></table>

    <h2>Servicio</h2>
    <table class="facts">
        <tr><td class="k">Cliente</td><td>{{ $service->client->name }}@if ($service->client->rfc) <span class="mono">{{ $service->client->rfc }}</span>@endif</td></tr>
        <tr><td class="k">Servicio</td><td>{{ $service->name }}</td></tr>
        @if (filled($service->description))
            <tr><td class="k">Descripción</td><td>{{ $service->description }}</td></tr>
        @endif
        @if ($service->starts_on)
            <tr><td class="k">Periodo</td><td>{{ F::date($service->starts_on) }} al {{ F::date($service->ends_on) }}</td></tr>
        @endif
        @if ($service->amount_cents)
            <tr><td class="k">Monto acordado</td><td>{{ F::moneyHtml((int) $service->amount_cents) }} MXN</td></tr>
        @endif
    </table>

    <h2>Facturas y evidencia</h2>
    @forelse ($invoices as $n => $i)
        <table class="ledger" style="margin-bottom: 4mm; page-break-inside: avoid;">
            <thead><tr><th colspan="2">{{ sprintf('%02d', $n + 1) }} · {{ $i['label'] }}</th><th class="num">{{ F::moneyHtml((int) $i['total_cents']) }}</th></tr></thead>
            <tbody>
                @if ($i['cfdi_uuid'])
                    <tr><td style="width: 30%;" class="muted">Folio fiscal</td><td colspan="2" class="mono">{{ $i['cfdi_uuid'] }}</td></tr>
                    <tr><td class="muted">Estado en el SAT</td><td colspan="2">{{ $i['sat_estado_label'] ?? 'Sin consultar' }}</td></tr>
                @endif
                <tr><td style="width: 30%;" class="muted">Fecha · método</td><td colspan="2">{{ F::date($i['issued_at'] ? \Illuminate\Support\Carbon::parse($i['issued_at']) : null) }} · {{ $i['metodo_pago'] ?? '—' }}</td></tr>
                <tr><td class="muted">Cobro</td><td colspan="2">
                    @if ($i['collected_on'])
                        {{ F::date(\Illuminate\Support\Carbon::parse($i['collected_on'])) }} · {{ F::moneyHtml((int) $i['collected_amount_cents']) }}@if ($i['payment_reference']) · {{ $i['payment_reference'] }}@endif
                    @else
                        Sin cobro registrado
                    @endif
                </td></tr>
                @foreach ($i['evidence'] as $e)
                    <tr><td class="muted">{{ $e['label'] }}</td><td colspan="2">{{ $e['file'] ?? '' }}@if ($e['file'] && $e['note']) · @endif{{ $e['note'] }}</td></tr>
                @endforeach
                @if (count($i['missing']) > 0)
                    <tr><td class="muted">Falta probar</td><td colspan="2">{{ implode(', ', $i['missing']) }}</td></tr>
                @endif
                @foreach ($i['warnings'] as $w)
                    <tr><td class="muted">Aviso</td><td colspan="2">{{ $w }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p class="muted">Este servicio todavía no tiene facturas.</p>
    @endforelse

    <p class="note">Cada factura está en su carpeta del ZIP con su XML, su PDF y su evidencia. Consérvalo al menos cinco años (art. 30 del CFF).</p>
@endsection
