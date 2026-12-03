<x-email.layout title="Convite — revisão de documentos NR-1">
    <x-email.title>Convite para revisão de documentos NR-1</x-email.title>
    <x-email.text>Olá, {{ $user->name }},</x-email.text>
    <x-email.text>A Talents criou um acesso de <strong>revisor externo</strong> para você, para a revisão documental dos relatórios NR-1.</x-email.text>
    <x-email.text>Seu usuário é o e-mail: <strong>{{ $user->email }}</strong></x-email.text>
    <x-email.button :href="$setPasswordUrl">Definir minha senha</x-email.button>
    <x-email.notice>O acesso aos documentos só é liberado quando a revisão externa estiver ativa na plataforma (exige verificação em duas etapas). Você verá apenas os documentos que a Talents compartilhar com você.</x-email.notice>
    <x-email.text muted>Se você não reconhece este cadastro, ignore este e-mail.</x-email.text>
</x-email.layout>
