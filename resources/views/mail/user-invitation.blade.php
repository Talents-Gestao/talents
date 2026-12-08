@php
    $reset = $user->hasCompletedRegistration();
@endphp
<x-email.layout :title="$reset ? 'Redefinição de senha' : 'Convite — portal '.$tenantBrand['name']">
    <x-email.title>{{ $reset ? 'Redefinição de senha' : ($tenantBrand['is_default'] ? 'Seu acesso ao Talents' : 'Seu acesso à '.$tenantBrand['name']) }}</x-email.title>
    <x-email.text>Olá,</x-email.text>
    @if ($reset)
        @if ($company)
            <x-email.text>Foi solicitada a <strong>redefinição de senha</strong> do seu acesso ao <strong>portal {{ $tenantBrand['name'] }}</strong> para a empresa <strong>{{ $company->name }}</strong>.</x-email.text>
        @else
            <x-email.text>Foi solicitada a <strong>redefinição de senha</strong> do seu acesso à <strong>equipe administrativa</strong> da plataforma {{ $tenantBrand['name'] }}.</x-email.text>
        @endif
        <x-email.text>Seu usuário é o e-mail: <strong>{{ $user->email }}</strong></x-email.text>
        <x-email.text>Para <strong>redefinir sua senha</strong> e entrar no portal, use o botão abaixo:</x-email.text>
        <x-email.button :href="$resetPasswordUrl">Redefinir senha e acessar</x-email.button>
        <x-email.text muted>Depois de redefinir a senha, faça login em: <a href="{{ url('/login') }}" style="color: {{ $tenantBrand['palette']['primary_text'] }};">{{ url('/login') }}</a></x-email.text>
        <x-email.text muted>Se você não solicitou esta redefinição, ignore este e-mail.</x-email.text>
    @else
        @if ($company)
            <x-email.text>Foi criado um <strong>acesso ao portal {{ $tenantBrand['name'] }}</strong> para a empresa <strong>{{ $company->name }}</strong>.</x-email.text>
        @else
            <x-email.text>Foi criado um <strong>acesso à equipe administrativa</strong> da plataforma {{ $tenantBrand['name'] }}.</x-email.text>
        @endif
        <x-email.text>Seu usuário é o e-mail: <strong>{{ $user->email }}</strong></x-email.text>
        <x-email.text>Para <strong>definir sua senha</strong> e entrar no portal, use o botão abaixo (o link permanece válido até você concluir o cadastro da senha):</x-email.text>
        <x-email.button :href="$resetPasswordUrl">Definir senha e acessar</x-email.button>
        <x-email.text muted>Depois de definir a senha, faça login em: <a href="{{ url('/login') }}" style="color: {{ $tenantBrand['palette']['primary_text'] }};">{{ url('/login') }}</a></x-email.text>
        <x-email.text muted>Se você não reconhece este cadastro, ignore este e-mail.</x-email.text>
    @endif
</x-email.layout>
