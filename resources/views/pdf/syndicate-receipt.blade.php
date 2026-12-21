@extends('pdf.layout')
@php
    use App\Support\DocumentFormat as F;
    use Illuminate\Support\Facades\Storage;
    $s = $receipt->syndicate;
    $logo = $s->logo_path && Storage::exists($s->logo_path) ? base64_encode((string) Storage::get($s->logo_path)) : '';
    $mime = str_ends_with(strtolower((string) $s->logo_path), '.png') ? 'image/png' : 'image/jpeg';
    $cancelled = $receipt->cancelled_at !== null;
@endphp

@section('doc-type', 'Recibo · '.$s->label())
@section('folio', 'Folio '.$receipt->folio)
@section('doc-title', 'Recibo')
@section('doc-subtitle', 'Constancia de dinero recibido')
@section('status')
    @if ($cancelled)<span class="stamp stamp-danger">Cancelado</span>@endif
@endsection

@section('content')
    <table class="title" style="margin-bottom: 7mm;"><tr>
        @if ($logo !== '')
            <td style="width: 26mm; vertical-align: middle;"><img src="data:{{ $mime }};base64,{{ $logo }}" style="max-height: 22mm; max-width: 24mm;" alt="{{ $s->label() }}"></td>
        @endif
        <td style="vertical-align: middle;">
            <div style="font-size: 11pt; font-weight: bold;">{{ $s->name }}</div>
            @if ($s->address)<div class="muted">{!! nl2br(e($s->address)) !!}</div>@endif
            @if ($s->registration)<div><b>Registro federal {{ $s->registration }}</b></div>@endif
        </td>
    </tr></table>

    <table class="hero"><tr>
        <td>
            <div class="overline">Recibimos de</div>
            <div class="amount-lg">{{ $receipt->company->name }}</div>
        </td>
        <td class="split" style="width: 42%;">
            <div class="overline">La cantidad de</div>
            <div class="amount-xl">{{ F::moneyHtml($receipt->amount_cents) }} <span class="currency">MXN</span></div>
        </td>
    </tr></table>

    <table class="facts">
        <tr><td class="k">Con letra</td><td><b>({{ $amountInWords }})</b></td></tr>
        <tr><td class="k">Por concepto de</td><td>{!! nl2br(e($receipt->concept)) !!}</td></tr>
        <tr><td class="k">Lugar y fecha</td><td>{{ $s->city ? $s->city.', a ' : '' }}{{ F::date($receipt->issued_on) }}</td></tr>
        <tr><td class="k">Folio</td><td class="mono">{{ $receipt->folio }}</td></tr>
    </table>

    @if ($cancelled)
        <h2>Cancelación</h2>
        <table class="facts">
            <tr><td class="k">Cancelado</td><td>{{ F::dateTime($receipt->cancelled_at) }} por {{ $receipt->cancelledBy?->name }}</td></tr>
            <tr><td class="k">Motivo</td><td>{{ $receipt->cancellation_reason }}</td></tr>
        </table>
    @endif

    <table class="signatures"><tr>
        <td><div class="line">Recibió<br>{{ $receipt->issuedBy->name }}</div></td>
        <td><div class="line">Sello del sindicato<br>&nbsp;</div></td>
    </tr></table>
@endsection
