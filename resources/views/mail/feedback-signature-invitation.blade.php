<x-email.layout title="Assinatura de feedback">
    <x-email.title>Feedback pronto para assinatura</x-email.title>
    <x-email.text>Olá, <strong>{{ $signature->signer_name }}</strong>,</x-email.text>
    <x-email.text>
        O feedback de alinhamento
        @if ($session->employee)
            com <strong>{{ $session->employee->name }}</strong>
        @endif
        está pronto para a sua assinatura digital.
    </x-email.text>
    <x-email.button :href="route('feedback.sign.show', $signature->token)">Abrir e assinar</x-email.button>
</x-email.layout>
