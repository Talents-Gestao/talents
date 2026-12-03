{{-- Destaque do preço: mensalidade (recorrente), parcela (parcelada) ou total (demais). Sempre o maior número do documento. --}}
@if($price->isRecurring())
    <p class="price-main">{{ $brl($price->monthlyCents) }} {!! $perMonth !!}</p>
    <p class="price-sub">durante {{ $price->monthsLabel() }}</p>
@elseif($price->isInstallments())
    <p class="price-main">{{ $price->installmentsCount }}x de {{ $brl($price->installmentCents) }}</p>
    @if($price->hasUnevenFirstInstallment())
        <p class="price-sub">1ª parcela de {{ $brl($price->firstInstallmentCents) }}</p>
    @endif
@else
    <p class="price-main">{{ $brl($price->totalCents) }}</p>
@endif
