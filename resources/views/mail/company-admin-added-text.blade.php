<x-email.plain>
Olá,

Você foi adicionado como administrador da empresa {!! $company->name !!} no portal da plataforma {!! $tenantBrand['name'] !!}.

Entre com o e-mail {!! $user->email !!} e a senha que você já usa. Se você administra mais de uma empresa, escolha qual acessar depois do login.

{!! url('/login') !!}

Se você não reconhece este acesso, ignore este e-mail e avise a {!! $tenantBrand['name'] !!}.
</x-email.plain>
