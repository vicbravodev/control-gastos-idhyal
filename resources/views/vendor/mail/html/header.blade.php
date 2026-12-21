@props(['url'])
@php($brand = \App\Support\Brand::current())
<tr>
<td class="header">
<table class="inner-header" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr><td style="height: 5px; background-color: {{ $brand['colors']['bar'] }}; font-size: 0; line-height: 0;">&nbsp;</td></tr>
<tr><td style="height: 2px; background-color: {{ $brand['colors']['accent'] }}; font-size: 0; line-height: 0;">&nbsp;</td></tr>
<tr>
<td style="padding: 20px 32px; background-color: #ffffff; border-bottom: 1px solid #E3E1D9;">
<a href="{{ $url }}" style="text-decoration: none;">
<img src="{{ asset($brand['logo']) }}" alt="{{ $brand['logo_alt'] }}" height="40" style="height: 40px; width: auto; vertical-align: middle; border: 0;">
<span style="vertical-align: middle; margin-left: 10px; font-size: 14px; font-weight: 600; color: #17191D;">{{ $slot }}</span>
</a>
</td>
</tr>
</table>
</td>
</tr>
