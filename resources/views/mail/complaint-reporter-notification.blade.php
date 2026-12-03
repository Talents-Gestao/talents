<x-email.layout title="Atualização do seu protocolo">
    <x-email.title>Atualização do seu protocolo</x-email.title>
    <x-email.text>Olá,</x-email.text>
    <x-email.text>{{ $bodyLine }}</x-email.text>
    <x-email.data title="Dados do protocolo" :rows="[
        ['label' => 'Empresa', 'value' => $companyName],
        ['label' => 'Protocolo', 'value' => $protocol],
    ]" />
    <x-email.button :href="$trackUrl">Acompanhar denúncia</x-email.button>
</x-email.layout>
