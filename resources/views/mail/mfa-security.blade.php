<x-email.layout :title="$heading">
    <x-email.title>{{ $heading }}</x-email.title>
    <x-email.text>Olá, <strong>{{ $user->name }}</strong>,</x-email.text>
    <x-email.text>{{ $what }}</x-email.text>
    <x-email.data title="Detalhes" :rows="[
        ['label' => 'Quando', 'value' => $when],
        ['label' => 'Endereço IP', 'value' => $ip],
    ]" />
    <x-email.notice tone="warning">Se foi você, não precisa fazer nada. Se não reconhece esta ação, avise a {{ $tenantBrand['name'] }} imediatamente e peça o reset da verificação em duas etapas.</x-email.notice>
    <x-email.button :href="url('/login')">{{ $tenantBrand['is_default'] ? 'Entrar no Talents' : 'Entrar na '.$tenantBrand['name'] }}</x-email.button>
</x-email.layout>
