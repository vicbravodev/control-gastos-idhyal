@extends('pdf.layout')
@php use App\Support\DocumentFormat as F; @endphp

@section('doc-type', 'Expediente de materialidad')
@section('folio', $expenseRequest->folio ?? '#'.$expenseRequest->id)
@section('doc-title', 'Expediente de materialidad')
@section('doc-subtitle', 'Resumen de la solicitud, sus comprobantes y la evidencia de que el gasto ocurrió')
@section('status')<span class="stamp stamp-{{ F::tone($expenseRequest->status) }}">{{ $expenseRequest->status->label() }}</span>@endsection

@section('content')
    @php
        $paid = (int) $expenseRequest->payments->sum('amount_cents');
        $reported = (int) $reports->filter(fn ($r) => $r['report']->status !== \App\Enums\ExpenseReportStatus::Rejected)->sum(fn ($r) => $r['report']->reported_amount_cents);
    @endphp
    <table class="hero"><tr>
        <td style="width: 46%;">
            <div class="overline">Monto comprobado</div>
            <div class="amount-xl">{{ F::moneyHtml($reported) }} <span class="currency">MXN</span></div>
        </td>
        <td class="side">
            <table class="facts">
                <tr><td class="k">Aprobado</td><td>{{ F::moneyHtml((int) ($expenseRequest->approved_amount_cents ?? $expenseRequest->requested_amount_cents)) }} MXN</td></tr>
                <tr><td class="k">Pagado</td><td>{{ F::moneyHtml($paid) }} MXN</td></tr>
                <tr><td class="k">Generado</td><td>{{ F::dateTime($generatedAt) }}</td></tr>
            </table>
        </td>
    </tr></table>

    <h2>Solicitud</h2>
    <table class="facts">
        <tr><td class="k">Solicitante</td><td>{{ $expenseRequest->user->name }}</td></tr>
        <tr><td class="k">Concepto</td><td>{{ $expenseRequest->conceptLabel() }} <span class="muted">· evidencia: {{ $profile->label() }}</span></td></tr>
        @if (filled($expenseRequest->concept_description))
            <tr><td class="k">Justificación</td><td>{{ $expenseRequest->concept_description }}</td></tr>
        @endif
        @if ($expenseRequest->trip_destination !== null)
            <tr><td class="k">Viaje</td><td>{{ $expenseRequest->trip_destination }} · {{ F::date($expenseRequest->trip_starts_on) }} al {{ F::date($expenseRequest->trip_ends_on) }}</td></tr>
            <tr><td class="k">Motivo del viaje</td><td>{{ $expenseRequest->trip_purpose }}</td></tr>
        @endif
        <tr><td class="k">Creada</td><td>{{ F::dateTime($expenseRequest->created_at) }}</td></tr>
    </table>

    @if (count($travelWarnings) > 0)
        <h2>Avisos de viáticos</h2>
        <ul>
            @foreach ($travelWarnings as $w)
                <li>{{ $w }}</li>
            @endforeach
        </ul>
    @endif

    <h2>Aprobaciones</h2>
    <table class="ledger">
        <thead><tr><th style="width: 9%;">Paso</th><th>Paso de</th><th>Registró</th><th>Fecha</th><th style="text-align: right;">Resultado</th></tr></thead>
        <tbody>
            @forelse ($expenseRequest->approvals->sortBy('step_order') as $a)
                <tr>
                    <td>{{ $a->step_order }}</td>
                    <td>{{ $a->approver?->name ?? '—' }} <span class="muted">· {{ $a->approver_type->label() }}</span></td>
                    <td>{{ $a->actor?->name ?? '—' }}</td>
                    <td style="white-space: nowrap;">{{ F::dateTime($a->acted_at) }}</td>
                    <td style="text-align: right;"><span class="stamp stamp-{{ F::tone($a->status) }}">{{ $a->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">Sin cadena de aprobación (reembolso).</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($expenseRequest->payments->isNotEmpty())
        <h2>Pagos</h2>
        <table class="ledger">
            <thead><tr><th>Fecha</th><th>Método</th><th>Registró</th><th class="num">Monto</th></tr></thead>
            <tbody>
                @foreach ($expenseRequest->payments as $p)
                    <tr>
                        <td>{{ F::date($p->paid_on) }}</td>
                        <td>{{ $p->payment_method->label() }}</td>
                        <td>{{ $p->recordedBy?->name ?? '—' }}</td>
                        <td class="num">{{ F::moneyHtml((int) $p->amount_cents) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Comprobantes y evidencia</h2>
    @forelse ($reports as $i => $row)
        @php $r = $row['report']; @endphp
        <table class="ledger" style="margin-bottom: 4mm; page-break-inside: avoid;">
            <thead><tr><th colspan="2">{{ sprintf('%02d', $i + 1) }} · {{ $r->label ?? $r->cfdi_emisor_nombre ?? $r->document_type->label() }} <span class="stamp stamp-{{ F::tone($r->status) }}">{{ $r->status->label() }}</span></th><th class="num">{{ F::moneyHtml((int) $r->reported_amount_cents) }}</th></tr></thead>
            <tbody>
                <tr><td style="width: 30%;" class="muted">Documento</td><td colspan="2">{{ $r->document_type->label() }}</td></tr>
                @if ($r->cfdi_uuid)
                    <tr><td class="muted">Emisor</td><td colspan="2">{{ $r->cfdi_emisor_nombre }} <span class="mono">{{ $r->cfdi_emisor_rfc }}</span></td></tr>
                    <tr><td class="muted">Folio fiscal</td><td colspan="2" class="mono">{{ $r->cfdi_uuid }}</td></tr>
                    <tr><td class="muted">Fecha · forma de pago</td><td colspan="2">{{ F::date($r->cfdi_fecha) }} · {{ $r->cfdi_forma_pago ?? '—' }}</td></tr>
                    <tr><td class="muted">Estado en el SAT</td><td colspan="2">{{ $r->sat_estado?->label() ?? 'Sin consultar' }}@if ($r->sat_checked_at) <span class="muted">· {{ F::dateTime($r->sat_checked_at) }}</span>@endif</td></tr>
                @endif
                @foreach ($row['evidence'] as $e)
                    <tr><td class="muted">{{ $e['label'] }}</td><td colspan="2">{{ $e['file'] ?? '' }}@if ($e['file'] && $e['note']) · @endif{{ $e['note'] }} <span class="sub">{{ collect([$e['by'], F::dateTime($e['at'])])->filter()->implode(' · ') }}</span></td></tr>
                @endforeach
                @if (count($row['missing']) > 0)
                    <tr><td class="muted">Falta</td><td colspan="2">{{ implode(', ', $row['missing']) }}</td></tr>
                @endif
                @foreach ($row['fiscal_warnings'] as $w)
                    <tr><td class="muted">Aviso fiscal</td><td colspan="2">{{ $w }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p class="muted">Todavía no hay comprobantes.</p>
    @endforelse

    @if ($expenseRequest->settlement)
        <h2>Liquidación</h2>
        <table class="facts">
            <tr><td class="k">Estado</td><td>{{ $expenseRequest->settlement->status->label() }}</td></tr>
            <tr><td class="k">Diferencia</td><td>{{ F::moneyHtml((int) $expenseRequest->settlement->difference_cents) }} MXN</td></tr>
        </table>
    @endif

    <h2>Bitácora</h2>
    <table class="ledger">
        <thead><tr><th style="width: 24%;">Fecha</th><th>Movimiento</th><th>Quién</th></tr></thead>
        <tbody>
            @foreach ($timeline as $t)
                <tr>
                    <td style="white-space: nowrap;">{{ F::dateTime($t['occurred_at'] ? \Illuminate\Support\Carbon::parse($t['occurred_at']) : null) }}</td>
                    <td>{{ $t['label'] }}@if ($t['note'])<span class="sub">{{ $t['note'] }}</span>@endif</td>
                    <td>{{ $t['actor_name'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="note">Los archivos están en las carpetas del ZIP: 01-solicitud, 02-pagos, 03-comprobaciones (con su evidencia) y 04-liquidacion. Consérvalo al menos cinco años (art. 30 del CFF).</p>
@endsection
