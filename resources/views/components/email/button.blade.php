@props([
    'href',
    'fallback' => true,
])
{{--
    Botão de ação «à prova de Outlook»: VML (roundrect) no Outlook desktop e <a> com estilo inline nos demais. Abaixo,
    o mesmo link em texto, para clientes que bloqueiam botões. Cor da marca ($tenantBrand['email']) com texto em contraste AA.
--}}
@php
    $palette = $tenantBrand['palette'];
    ['accent' => $accent, 'on_accent' => $onAccent] = $tenantBrand['email'];
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 8px 0 16px; border-collapse: collapse;">
    <tr>
        <td align="center">
            <!--[if mso]>
            <v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="{{ $href }}" style="height:46px;v-text-anchor:middle;width:280px;" arcsize="14%" stroke="f" fillcolor="{{ $accent }}">
                <w:anchorlock/>
                <center style="color:{{ $onAccent }};font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;">{{ $slot }}</center>
            </v:roundrect>
            <![endif]-->
            <!--[if !mso]><!-->
            <a href="{{ $href }}" target="_blank" rel="noopener" style="display: inline-block; padding: 13px 28px; background-color: {{ $accent }}; border-radius: 6px; font-family: Arial, Helvetica, sans-serif; font-size: 15px; line-height: 20px; font-weight: bold; color: {{ $onAccent }}; text-decoration: none; mso-hide: all;">{{ $slot }}</a>
            <!--<![endif]-->
        </td>
    </tr>
</table>
@if ($fallback)
    <p style="margin: 0 0 16px; font-family: Arial, Helvetica, sans-serif; font-size: 13px; line-height: 20px; color: #4b5563; text-align: center;">
        Se o botão não funcionar, copie e cole este link no navegador:<br>
        <a href="{{ $href }}" target="_blank" rel="noopener" style="color: {{ $palette['primary_text'] }}; text-decoration: underline; word-break: break-all;">{{ $href }}</a>
    </p>
@endif
