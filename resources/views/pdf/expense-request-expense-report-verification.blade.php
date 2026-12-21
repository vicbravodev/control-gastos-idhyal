@extends('pdf.layout')
@php use App\Support\DocumentFormat as F; @endphp

@section('doc-type', 'Acuse de comprobación')
@section('folio', $expenseRequest->folio ?? '#'.$expenseRequest->id)
@section('doc-title', 'Acuse de comprobación')
@section('doc-subtitle', 'Constancia de que la comprobación se envió a revisión')
@section('status')<span class="stamp stamp-{{ F::tone($expenseReport->status) }}">{{ $expenseReport->status->label() }}</span>@endsection

@section('content')
    @php
        $paid = (int) $expenseRequest->payments->sum('amount_cents');
        $reported = (int) $expenseReport->reported_amount_cents;
    @endphp
    <table class="hero"><tr>
        <td style="width: 46%;">
            <div class="overline">Monto comprobado</div>
            <div class="amount-xl">{{ F::moneyHtml($reported) }} <span class="currency">MXN</span></div>
        </td>
        <td class="side">
            <table class="facts">
                <tr><td class="k">Monto entregado</td><td>{{ F::moneyHtml($paid) }} MXN</td></tr>
                <tr><td class="k">{{ $paid > $reported ? 'Por devolver' : ($paid < $reported ? 'Por reembolsar' : 'Diferencia') }}</td><td>{{ F::moneyHtml(abs($paid - $reported)) }} MXN</td></tr>
                <tr><td class="k">Enviada</td><td>{{ F::dateTime($expenseReport->submitted_at) }}</td></tr>
            </table>
        </td>
    </tr></table>

    <h2>Solicitud</h2>
    <table class="facts">
        <tr><td class="k">Solicitante</td><td>{{ $expenseRequest->user->name }}</td></tr>
        <tr><td class="k">Concepto</td><td>{{ $expenseRequest->conceptLabel() }}</td></tr>
        <tr><td class="k">Estado de la solicitud</td><td>{{ $expenseRequest->status->label() }}</td></tr>
    </table>

    <p class="note">La diferencia es preliminar: contabilidad la confirma al revisar la comprobación.</p>
@endsection
