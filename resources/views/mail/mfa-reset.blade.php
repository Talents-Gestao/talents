<x-email.layout title="Verificação em duas etapas resetada">
    <x-email.title>Verificação em duas etapas resetada</x-email.title>
    <x-email.text>Olá, <strong>{{ $user->name }}</strong>,</x-email.text>
    <x-email.text>A verificação em duas etapas da sua conta {{ $tenantBrand['name'] }} foi resetada por <strong>{{ $by }}</strong>.</x-email.text>
    <x-email.text>O aplicativo autenticador e os códigos de recuperação antigos não valem mais. Na próxima vez que o sistema pedir, faça uma nova inscrição.</x-email.text>
    <x-email.notice tone="warning">Se você não esperava este reset, avise a {{ $tenantBrand['name'] }} imediatamente.</x-email.notice>
    <x-email.button :href="url('/login')">{{ $tenantBrand['is_default'] ? 'Entrar no Talents' : 'Entrar na '.$tenantBrand['name'] }}</x-email.button>
</x-email.layout>
