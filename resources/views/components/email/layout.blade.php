@props([
    'title' => 'Talents',
    'preheader' => null,
])
{{--
    Layout único dos e-mails do Talents. Compatível com clientes de e-mail (Outlook desktop incluso): layout só em
    tabelas, CSS inline, sem flex/grid, largura máxima de 600 px e fontes seguras (Arial/Helvetica). Fundo cinza-claro,
    card branco centralizado, logo da Talents por URL absoluta (APP_URL) e rodapé discreto.
    Peças: <x-email.title>, <x-email.text>, <x-email.data>, <x-email.button> e <x-email.notice>.
--}}
<!DOCTYPE html>
<html lang="pt-BR" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <title>{{ $title }}</title>
    <!--[if mso]>
    <noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript>
    <style>table, td, p, a { font-family: Arial, Helvetica, sans-serif !important; }</style>
    <![endif]-->
</head>
<body style="margin: 0; padding: 0; width: 100%; background-color: #f3f1f6; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%;">
    @if ($preheader)
        <div style="display: none; max-height: 0; overflow: hidden; mso-hide: all; font-size: 1px; line-height: 1px; color: #f3f1f6; opacity: 0;">{{ $preheader }}</div>
    @endif
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f3f1f6; border-collapse: collapse;">
        <tr>
            <td align="center" style="padding: 32px 16px;">
                <!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 600px; width: 100%; background-color: #ffffff; border: 1px solid #e4dfea; border-radius: 10px; border-collapse: separate;">
                    <tr>
                        <td align="center" style="padding: 32px 32px 8px;">
                            <img src="{{ url('images/logo.png') }}" alt="Talents" width="168" height="66" style="display: block; width: 168px; max-width: 70%; height: auto; border: 0; outline: none; text-decoration: none;">
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 8px 32px 32px; font-family: Arial, Helvetica, sans-serif; font-size: 15px; line-height: 24px; color: #1f2937; text-align: left;">
                            {{ $slot }}
                        </td>
                    </tr>
                </table>
                <!--[if mso]></td></tr></table><![endif]-->
                <!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 600px; width: 100%; border-collapse: collapse;">
                    <tr>
                        <td align="center" style="padding: 20px 24px 0; font-family: Arial, Helvetica, sans-serif; font-size: 12px; line-height: 18px; color: #5b5466;">
                            <strong style="color: #3f3748;">Talents Gestão de Pessoas</strong><br>
                            Este é um e-mail automático enviado pelo sistema Talents.<br>
                            <a href="{{ url('/') }}" style="color: #632a7e; text-decoration: underline;">{{ preg_replace('~^https?://~', '', rtrim(url('/'), '/')) }}</a>
                        </td>
                    </tr>
                </table>
                <!--[if mso]></td></tr></table><![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
