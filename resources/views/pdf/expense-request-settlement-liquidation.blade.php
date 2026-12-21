@extends('pdf.layout')
@php use App\Support\DocumentFormat as F; @endphp

@section('doc-type', 'Recibo de liquidación')
@section('folio', $expenseRequest->folio ?? '#'.$expenseRequest->id)
@section('doc-title', 'Recibo de liquidación')
@section('doc-subtitle', 'Cierre del saldo entre lo entregado y lo comprobado')
@section('status')<span class="stamp stamp-{{ F::tone($settlement->status) }}">{{ $settlement->status->label() }}</span>@endsection

@section('content')
    @php
        $diff = (int) $settlement->difference_cents;
        $meaning = match (true) {
            // difference = entregado - comprobado
            $diff > 0 => 'El solicitante devolvió a la empresa',
            $diff < 0 => 'La empresa reembolsó al solicitante',
            default => 'Sin saldo pendiente',
        };
    @endphp

    <h2>Conciliación</h2>
    <table class="ledger">
        <tbody>
            <tr><td>Monto entregado</td><td class="num">{{ F::moneyHtml((int) $settlement->basis_amount_cents) }}</td></tr>
            <tr><td>Monto comprobado</td><td class="num">{{ F::moneyHtml((int) $settlement->reported_amount_cents) }}</td></tr>
        </tbody>
        <tfoot>
            <tr><td>{{ $meaning }}</td><td class="num">{{ F::moneyHtml(abs($diff)) }} <span class="currency">MXN</span></td></tr>
            <tr class="rule"><td colspan="2"></td></tr>
        </tfoot>
    </table>

    <h2>Solicitud</h2>
    <table class="facts">
        <tr><td class="k">Solicitante</td><td>{{ $expenseRequest->user->name }}</td></tr>
        <tr><td class="k">Concepto</td><td>{{ $expenseRequest->conceptLabel() }}</td></tr>
        @if (filled($expenseRequest->concept_description))
            <tr><td class="k">Detalle</td><td>{{ $expenseRequest->concept_description }}</td></tr>
        @endif
    </table>

    <h2>Evidencia</h2>
    <table class="facts">
        <tr><td class="k">Archivo</td><td>{{ $evidence->original_filename }}</td></tr>
        <tr><td class="k">Cargada por</td><td>{{ $evidence->uploadedBy->name }}</td></tr>
        <tr><td class="k">Fecha</td><td>{{ F::dateTime($evidence->created_at) }}</td></tr>
    </table>

    <table class="signatures"><tr>
        <td><div class="line">Contabilidad<br><span class="muted">{{ $evidence->uploadedBy->name }}</span></div></td>
        <td><div class="line">Solicitante<br><span class="muted">{{ $expenseRequest->user->name }}</span></div></td>
    </tr></table>
@endsection
