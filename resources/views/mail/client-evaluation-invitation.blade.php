<x-email.layout :title="'Sua avaliação sobre a '.$tenantBrand['name']">
    <x-email.title>Sua avaliação sobre a {{ $tenantBrand['name'] }}</x-email.title>
    <x-email.text>Olá, <strong>{{ $evaluation->respondent_name }}</strong>,</x-email.text>
    <x-email.text>
        A {{ $tenantBrand['name'] }} gostaria de ouvir a sua avaliação sobre o nosso trabalho
        @if ($evaluation->company)
            com <strong>{{ $evaluation->company->name }}</strong>
        @endif
        no ciclo <strong>{{ $evaluation->cycleLabel() }}</strong>. Leva cerca de 2 minutos.
    </x-email.text>
    <x-email.button :href="$evaluation->publicUrl()">Avaliar agora</x-email.button>
    <x-email.text muted>O link é pessoal, aceita uma resposta e vale até {{ $evaluation->expires_at?->timezone(config('app.timezone'))->format('d/m/Y') }}.</x-email.text>
</x-email.layout>
