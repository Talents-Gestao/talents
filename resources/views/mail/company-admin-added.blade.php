<x-email.layout title="Novo acesso de administrador">
    <x-email.title>Novo acesso de administrador</x-email.title>
    <x-email.text>Olá,</x-email.text>
    <x-email.text>Você foi adicionado como administrador da empresa <strong>{{ $company->name }}</strong> no portal da plataforma {{ $tenantBrand['name'] }}.</x-email.text>
    <x-email.text>Entre com o e-mail <strong>{{ $user->email }}</strong> e a senha que você já usa. Se você administra mais de uma empresa, escolha qual acessar depois do login.</x-email.text>
    <x-email.button :href="url('/login')">Entrar no portal</x-email.button>
    <x-email.text muted>Se você não reconhece este acesso, ignore este e-mail e avise a {{ $tenantBrand['name'] }}.</x-email.text>
</x-email.layout>
