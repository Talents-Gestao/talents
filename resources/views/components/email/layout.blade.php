@props([
    'title' => null,
    'preheader' => null,
])
{{--
    Layout único de TODOS os e-mails, com a marca do inquilino corrente ($tenantBrand, view composer). Compatível com
    clientes de e-mail (Outlook desktop incluso): só tabelas, CSS inline, sem flex/grid, sem SVG nem fontes externas.
    Barra de largura total na cor da marca com o logo centralizado (PNG por URL absoluta; sem logo, o nome), corpo em
    coluna de até 600 px e rodapé padrão. `color-scheme: light only` evita que o modo escuro inverta a barra e o logo.
    Peças: <x-email.title>, <x-email.text>, <x-email.data>, <x-email.button> e <x-email.notice>.
    Versão em texto: <x-email.plain>.
--}}
@php
    $palette = $tenantBrand['palette'];
    $brandEmail = $tenantBrand['email'];
@endphp
<!DOCTYPE html>
<html lang="pt-BR" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light only">
    <meta name="supported-color-schemes" content="light only">
    <title>{{ $title ?? $tenantBrand['name'] }}</title>
    <!--[if mso]>
    <noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript>
    <style>table, td, p, a { font-family: Arial, Helvetica, sans-serif !important; }</style>
    <![endif]-->
</head>
<body style="margin: 0; padding: 0; width: 100%; background-color: {{ $palette['page_bg'] }}; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%;">
    @if ($preheader)
        <div style="display: none; max-height: 0; overflow: hidden; mso-hide: all; font-size: 1px; line-height: 1px; color: {{ $palette['page_bg'] }}; opacity: 0;">{{ $preheader }}</div>
    @endif
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width: 100%; background-color: {{ $palette['page_bg'] }}; border-collapse: collapse;">
        <tr>
            <td data-email="bar" align="center" bgcolor="{{ $brandEmail['bar_color'] }}" style="padding: 20px 16px; background-color: {{ $brandEmail['bar_color'] }};">
                @if ($brandEmail['logo_url'])
                    <img src="{{ $brandEmail['logo_url'] }}" alt="{{ $tenantBrand['name'] }}" width="{{ $brandEmail['logo_width'] }}"@if ($brandEmail['logo_height']) height="{{ $brandEmail['logo_height'] }}"@endif style="display: block; width: {{ $brandEmail['logo_width'] }}px; max-width: 70%; height: auto; border: 0; outline: none; text-decoration: none;">
                @else
                    <span style="display: block; font-family: Arial, Helvetica, sans-serif; font-size: 26px; line-height: 34px; font-weight: bold; letter-spacing: 1px; color: {{ $palette['primary_text'] }};">{{ $tenantBrand['name'] }}</span>
                @endif
            </td>
        </tr>
        <tr>
            <td align="center" style="padding: 24px 12px 32px;">
                <!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 600px; width: 100%; background-color: #ffffff; border: 1px solid {{ $palette['border'] }}; border-radius: 10px; border-collapse: separate;">
                    <tr>
                        <td bgcolor="#ffffff" style="padding: 24px 24px 16px; font-family: Arial, Helvetica, sans-serif; font-size: 15px; line-height: 24px; color: #1f2937; text-align: left;">
                            {{ $slot }}
                        </td>
                    </tr>
                </table>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 600px; width: 100%; border-collapse: collapse;">
                    <tr>
                        <td align="center" style="padding: 20px 24px 0; font-family: Arial, Helvetica, sans-serif; font-size: 12px; line-height: 18px; color: {{ $palette['footer'] }};">
                            <strong style="color: {{ $palette['footer_strong'] }};">{{ $tenantBrand['legal_name'] }}</strong><br>
                            Este é um e-mail automático enviado pelo sistema {{ $tenantBrand['name'] }}.<br>
                            <a href="{{ url('/') }}" style="color: {{ $palette['primary_text'] }}; text-decoration: underline;">{{ preg_replace('~^https?://~', '', rtrim(url('/'), '/')) }}</a>
                        </td>
                    </tr>
                </table>
                <!--[if mso]></td></tr></table><![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
