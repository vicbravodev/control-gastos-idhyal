@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
@php($brandColor = \App\Support\Brand::current()['mail']['button'])
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td>
<a href="{{ $url }}" class="button button-{{ $color }}" target="_blank" rel="noopener" @if ($color === 'primary') style="background-color: {{ $brandColor }}; border-color: {{ $brandColor }}; border-top: 8px solid {{ $brandColor }}; border-right: 18px solid {{ $brandColor }}; border-bottom: 8px solid {{ $brandColor }}; border-left: 18px solid {{ $brandColor }}; border-radius: 4px;" @endif>{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
