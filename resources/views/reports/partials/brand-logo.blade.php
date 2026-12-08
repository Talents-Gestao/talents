{{-- Logo do inquilino no cabeçalho dos PDFs; sem logo (inquilino que ainda não enviou), o nome em texto. --}}
@if (! empty($logo))
    <img src="{{ $logo }}" alt="{{ $tenantBrand['name'] }}">
@else
    <span style="font-size: 20px; font-weight: bold; letter-spacing: 1px; color: {{ $tenantBrand['doc']['#4a2070'] }};">{{ $tenantBrand['name'] }}</span>
@endif
