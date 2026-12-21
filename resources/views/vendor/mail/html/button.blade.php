@props(['url'])
@php($brandColor = \App\Support\Brand::current()['colors']['brand'])
<table class="action" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="left">
<a href="{{ $url }}" class="button" target="_blank" rel="noopener" style="display: inline-block; background-color: {{ $brandColor }}; border: 0; border-radius: 6px; color: #ffffff; font-size: 15px; font-weight: 600; padding: 12px 22px; text-decoration: none;">{!! $slot !!}</a>
</td>
</tr>
</table>
