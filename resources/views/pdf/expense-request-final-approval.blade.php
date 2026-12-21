@extends('pdf.layout')
@php use App\Support\DocumentFormat as F; @endphp

@section('doc-type', 'Recibo de aprobación')
@section('folio', $expenseRequest->folio ?? '#'.$expenseRequest->id)
@section('doc-title', 'Recibo de aprobación')
@section('doc-subtitle', 'La solicitud completó su cadena de aprobación')

@section('content')
    @php $lastApproval = $expenseRequest->approvals->whereNotNull('acted_at')->sortBy('acted_at')->last(); @endphp
    <table class="hero"><tr>
        <td style="width: 46%;">
            <div class="overline">Monto aprobado</div>
            <div class="amount-xl">{{ F::moneyHtml((int) ($expenseRequest->approved_amount_cents ?? $expenseRequest->requested_amount_cents)) }} <span class="currency">MXN</span></div>
        </td>
        <td class="side">
            <table class="facts">
                <tr><td class="k">Solicitado</td><td>{{ F::moneyHtml((int) $expenseRequest->requested_amount_cents) }} MXN</td></tr>
                <tr><td class="k">Aprobada</td><td>{{ F::dateTime($lastApproval?->acted_at) }}</td></tr>
                <tr><td class="k">Entrega</td><td>{{ $expenseRequest->delivery_method->label() }}</td></tr>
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
    </table>

    <h2>Aprobaciones</h2>
    <table class="ledger">
        <thead><tr><th style="width: 9%;">Paso</th><th>Paso de</th><th>Registró</th><th>Fecha</th><th style="text-align: right;">Resultado</th></tr></thead>
        <tbody>
            @foreach ($expenseRequest->approvals->sortBy('step_order') as $a)
                <tr>
                    <td>{{ $a->step_order }}</td>
                    <td>{{ $a->approver?->name ?? '—' }} <span class="muted">· {{ $a->approver_type->label() }}</span></td>
                    <td>{{ $a->actor?->name ?? '—' }}</td>
                    <td style="white-space: nowrap;">{{ F::dateTime($a->acted_at) }}</td>
                    <td style="text-align: right;"><span class="stamp stamp-{{ F::tone($a->status) }}">{{ $a->status->label() }}</span></td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
