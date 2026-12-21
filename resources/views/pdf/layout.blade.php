@php
    use App\Support\DocumentFormat as F;
    $c = $brand['colors'];
    $logoPath = public_path($brand['logo']);
    $logoData = is_readable($logoPath) ? base64_encode((string) file_get_contents($logoPath)) : '';
    $font = fn (string $file) => 'file://'.resource_path('fonts/'.$file);
    $landscape = ($orientation ?? 'portrait') === 'landscape';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>@yield('doc-title') · @yield('folio')</title>
<style>
    @font-face { font-family: 'Plex'; font-weight: normal; src: url('{{ $font('IBMPlexSans-Regular.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Plex'; font-weight: bold; src: url('{{ $font('IBMPlexSans-SemiBold.ttf') }}') format('truetype'); }
    @font-face { font-family: 'PlexMono'; font-weight: normal; src: url('{{ $font('IBMPlexMono-Regular.ttf') }}') format('truetype'); }
    @font-face { font-family: 'PlexMono'; font-weight: bold; src: url('{{ $font('IBMPlexMono-SemiBold.ttf') }}') format('truetype'); }

    @page { margin: 30mm 16mm 20mm 16mm; }
    body { font-family: 'Plex', sans-serif; font-size: 9pt; line-height: 1.3; color: #17191D; margin: 0; }
    b, strong, th, h1, h2 { font-weight: bold; }

    /* Encabezado y pie en cada hoja */
    .running-head { position: fixed; top: -30mm; left: -16mm; right: -16mm; height: 26mm; }
    .running-head .bar { height: 2.2mm; background: {{ $c['bar'] }}; }
    .running-head .accent { height: 0.7mm; background: {{ $c['accent'] }}; }
    .running-head table { width: 100%; border-collapse: collapse; margin-top: 5mm; }
    .running-head td { vertical-align: middle; padding: 0 16mm; }
    .running-head img { height: 13mm; }
    .running-head .brand-name { font-size: 12pt; font-weight: bold; }
    .running-head .doc-type { font-size: 6.5pt; letter-spacing: 0.08em; text-transform: uppercase; color: #646873; text-align: right; }
    .running-head .folio { font-family: 'PlexMono', monospace; font-size: 11pt; font-weight: bold; text-align: right; }
    .running-foot { position: fixed; bottom: -13mm; left: 0; right: 0; height: 8mm; border-top: 0.25mm solid #E3E1D9; padding-top: 2mm; font-size: 7pt; color: #646873; }

    /* Título */
    .title { width: 100%; border-collapse: collapse; margin: 0 0 6mm; }
    .title td { vertical-align: bottom; padding: 0; }
    h1 { font-size: 19pt; line-height: 1.15; margin: 0; letter-spacing: -0.01em; }
    .subtitle { font-size: 9pt; color: #646873; margin: 1.5mm 0 0; }

    /* Sellos de estado */
    .stamp { padding: 0.3mm 1.6mm; border-radius: 0.8mm; font-size: 7pt; font-weight: bold; white-space: nowrap; }
    .stamp-pending { background: #FBF1DC; color: #7A4A00; }
    .stamp-review { background: #E5EFF8; color: #1D4E7A; }
    .stamp-done { background: #E3F3EA; color: #1D5E3A; }
    .stamp-danger { background: #FBE7E5; color: #8E241D; }
    .stamp-neutral { background: #ECEBE6; color: #4A4E57; }

    /* Cifra principal */
    .hero { width: 100%; border-collapse: collapse; border: 0.25mm solid #E3E1D9; border-top: 0.8mm solid {{ $c['brand'] }}; margin-bottom: 7mm; }
    .hero td { padding: 4mm 5mm; vertical-align: top; }
    .hero td.split { border-left: 0.25mm solid #E3E1D9; }
    .hero td.side { border-left: 0.25mm solid #E3E1D9; padding-top: 2mm; padding-bottom: 2mm; }
    .overline { font-size: 6.5pt; letter-spacing: 0.08em; text-transform: uppercase; color: #646873; font-weight: bold; }
    .amount-xl { font-size: 22pt; line-height: 1.2; font-weight: bold; }
    .amount-lg { font-size: 13pt; line-height: 1.3; font-weight: bold; }
    .cents { color: #646873; }
    .currency { font-size: 8pt; color: #646873; font-weight: normal; }

    /* Secciones */
    h2 { font-size: 7pt; letter-spacing: 0.08em; text-transform: uppercase; color: #444851; margin: 7mm 0 2mm; padding-bottom: 1.5mm; border-bottom: 0.25mm solid #C9C6BA; }
    .facts { width: 100%; border-collapse: collapse; }
    .facts td { padding: 1.4mm 0; border-bottom: 0.2mm solid #E3E1D9; vertical-align: top; }
    .facts .k { width: 34%; color: #646873; }
    .facts tr:last-child td { border-bottom: none; }
    .mono { font-family: 'PlexMono', monospace; font-size: 8pt; }
    .muted { color: #646873; }

    /* Tabla contable */
    .ledger { width: 100%; border-collapse: collapse; }
    .ledger th { background: #EEEDE7; color: #444851; font-size: 6.5pt; letter-spacing: 0.06em; text-transform: uppercase; text-align: left; padding: 2mm 2mm; border-bottom: 0.3mm solid #C9C6BA; }
    .ledger td { line-height: 1.2; padding: 1.2mm 2mm; border-bottom: 0.2mm solid #E3E1D9; vertical-align: top; }
    .ledger .num { text-align: right; white-space: nowrap; }
    .ledger .sub { display: block; font-size: 7pt; color: #646873; }
    .ledger tfoot td { font-weight: bold; border-top: 0.35mm solid #17191D; border-bottom: none; padding-bottom: 1mm; }
    .ledger tfoot tr.rule td { padding: 0; height: 0.6mm; border-top: 0.35mm solid #17191D; border-bottom: 0.35mm solid #17191D; }

    /* Firmas */
    .signatures { width: 100%; border-collapse: collapse; margin-top: 14mm; page-break-inside: avoid; }
    .signatures td { width: 50%; padding: 0 6mm; text-align: center; font-size: 8pt; color: #444851; }
    .signatures .line { border-top: 0.25mm solid #17191D; padding-top: 1.5mm; }
    .note { font-size: 7.5pt; color: #646873; margin-top: 6mm; }
</style>
</head>
<body>
<div class="running-head">
    <div class="bar"></div><div class="accent"></div>
    <table><tr>
        <td>
            @if ($logoData !== '')
                <img src="data:image/png;base64,{{ $logoData }}" alt="{{ $brand['logo_alt'] }}">
            @else
                <span class="brand-name">{{ $brand['name'] }}</span>
            @endif
        </td>
        <td>
            <div class="doc-type">@yield('doc-type')</div>
            <div class="folio">@yield('folio')</div>
        </td>
    </tr></table>
</div>

<div class="running-foot">
    {{ $brand['name'] }} · Control de gastos · Generado {{ F::dateTime($generatedAt) }}
</div>

<table class="title"><tr>
    <td>
        <h1>@yield('doc-title')</h1>
        @hasSection('doc-subtitle')<p class="subtitle">@yield('doc-subtitle')</p>@endif
    </td>
    <td style="text-align: right;">@yield('status')</td>
</tr></table>

@yield('content')
</body>
</html>
