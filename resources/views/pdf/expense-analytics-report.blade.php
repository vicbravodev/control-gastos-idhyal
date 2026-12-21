@extends('pdf.layout')
@php use App\Support\DocumentFormat as F; @endphp

@section('doc-type', 'Reporte')
@section('folio', F::date($generatedAt))
@section('doc-title', 'Reporte de gastos')
@section('doc-subtitle', count($activeFilters) > 0 ? implode(' · ', $activeFilters) : 'Todas las solicitudes')

@section('content')
    <table class="hero"><tr>
        <td style="width: 25%;">
            <div class="overline">Solicitudes</div>
            <div class="amount-lg">{{ number_format($summary['total_count']) }}</div>
        </td>
        <td class="split" style="width: 37%;">
            <div class="overline">Solicitado</div>
            <div class="amount-lg">{{ F::moneyHtml((int) $summary['total_requested_cents']) }} <span class="currency">MXN</span></div>
        </td>
        <td class="split">
            <div class="overline">Aprobado</div>
            <div class="amount-lg">{{ F::moneyHtml((int) $summary['total_approved_cents']) }} <span class="currency">MXN</span></div>
        </td>
    </tr></table>

    <table class="ledger">
        <thead><tr>
            <th>Folio</th><th>Solicitante</th><th>Región</th><th>Concepto</th><th>Estado</th>
            <th class="num">Solicitado</th><th class="num">Aprobado</th><th>Fecha</th>
        </tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td class="mono" style="white-space: nowrap;">{{ $row->folio ?? '#'.$row->id }}</td>
                    <td>{{ $row->user->name }}</td>
                    <td>{{ $row->user->region?->name ?? '—' }}</td>
                    <td>{{ $row->conceptLabel() }}</td>
                    <td><span class="stamp stamp-{{ F::tone($row->status) }}">{{ $row->status->label() }}</span></td>
                    <td class="num">{{ F::moneyHtml((int) $row->requested_amount_cents) }}</td>
                    <td class="num">{{ $row->approved_amount_cents !== null ? F::moneyHtml((int) $row->approved_amount_cents) : '—' }}</td>
                    <td style="white-space: nowrap;">{{ F::date($row->created_at) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5">Total · {{ $rows->count() }} solicitudes</td>
                <td class="num">{{ F::moneyHtml((int) $summary['total_requested_cents']) }}</td>
                <td class="num">{{ F::moneyHtml((int) $summary['total_approved_cents']) }}</td>
                <td></td>
            </tr>
            <tr class="rule"><td colspan="8"></td></tr>
        </tfoot>
    </table>
@endsection
