@props(['url'])
@php($brand = \App\Support\Brand::current())
<tr>
<td class="header" style="padding: 0;">
<div style="height: 6px; background-color: {{ $brand['mail']['bar'] }};"></div>
<div style="height: 3px; background-color: {{ $brand['mail']['accent'] }};"></div>
<a href="{{ $url }}" style="display: inline-block; padding: 24px 0 20px;">
<img src="{{ asset($brand['logo']) }}" alt="{{ $brand['logo_alt'] }}" height="48" style="height: 48px; width: auto; vertical-align: middle; border: 0;">
<span style="vertical-align: middle; margin-left: 10px; font-size: 15px; font-weight: 600; color: #17191D;">{{ $slot }}</span>
</a>
</td>
</tr>
