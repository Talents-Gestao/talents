{{-- Layout único das versões em texto simples: nome da marca, corpo e o mesmo rodapé do HTML. Texto puro, sem escape. --}}
{!! $tenantBrand['name'] !!}
========================================

{!! trim((string) $slot) !!}

--
{!! $tenantBrand['legal_name'] !!}
Este é um e-mail automático enviado pelo sistema {!! $tenantBrand['name'] !!}.
{!! url('/') !!}
