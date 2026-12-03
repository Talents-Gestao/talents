@props(['tone' => 'info'])
{{-- Aviso em destaque: caixa com borda à esquerda. `tone`: info (roxo da marca) ou warning (âmbar), texto AA. --}}
@php
    [$border, $background, $color] = $tone === 'warning'
        ? ['#b45309', '#fff7e6', '#78350f']
        : ['#632a7e', '#f7f2fa', '#3f1d52'];
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 0 0 16px; border-collapse: collapse;">
    <tr>
        <td style="padding: 12px 16px; background-color: {{ $background }}; border-left: 4px solid {{ $border }}; font-family: Arial, Helvetica, sans-serif; font-size: 14px; line-height: 21px; color: {{ $color }};">{{ $slot }}</td>
    </tr>
</table>
