@extends('pdf.layout')
@php use App\Support\DocumentFormat as F; @endphp

@section('doc-type', 'Acuse de solicitud')
@section('folio', $expenseRequest->folio ?? '#'.$expenseRequest->id)
@section('doc-title', 'Acuse de solicitud de gasto')
@section('doc-subtitle', 'Constancia de que la solicitud se recibió en el sistema')

@section('content')
    <table class="hero"><tr>
        <td style="width: 46%;">
            <div class="overline">Monto solicitado</div>
            <div class="amount-xl">{{ F::moneyHtml((int) $expenseRequest->requested_amount_cents) }} <span class="currency">MXN</span></div>
        </td>
        <td class="side">
            <table class="facts">
                <tr><td class="k">Recibida</td><td>{{ F::dateTime($expenseRequest->created_at) }}</td></tr>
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

    <h2>Quién debe aprobarla</h2>
    <table class="ledger">
        <thead><tr><th style="width: 12%;">Paso</th><th>Aprueba</th></tr></thead>
        <tbody>
            @foreach ($expenseRequest->approvals->sortBy('step_order') as $a)
                <tr>
                    <td>{{ $a->step_order }}</td>
                    <td>{{ $a->approver?->name ?? '—' }} <span class="muted">· {{ $a->approver_type->label() }}</span></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="note">Este acuse muestra la solicitud tal como se recibió. El avance de las aprobaciones se consulta en el sistema.</p>
@endsection
