<x-email.layout title="Novo interesse na Talents">
    <x-email.title>Novo interesse na Talents</x-email.title>
    <x-email.text>Olá,</x-email.text>
    <x-email.text><strong>{{ $submitterName }}</strong> pediu para saber mais sobre a <strong>Talents</strong>.</x-email.text>
    <x-email.data title="Dados do contato" :rows="[
        ['label' => 'Origem', 'value' => $sourceLabel],
        ['label' => 'Nome', 'value' => $submitterName],
        ['label' => 'E-mail', 'value' => $submitterEmail],
        ['label' => 'Telefone / WhatsApp', 'value' => $phone ?: '—'],
        ['label' => 'Empresa', 'value' => $company ?: '—'],
    ]" />
    <p style="margin: 0 0 8px; font-family: Arial, Helvetica, sans-serif; font-size: 12px; line-height: 16px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: {{ $tenantBrand['palette']['primary_text'] }};">Mensagem</p>
    <x-email.notice><span style="white-space: pre-wrap;">{{ $submitterMessage ?: '—' }}</span></x-email.notice>
</x-email.layout>
