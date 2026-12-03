{{-- Total de proposta recorrente/parcelada: só linha de apoio, fora do card, depois da parcela, menor, peso normal e cinza. --}}
@if($price->isRecurring())
    <p class="price-total">Investimento total no período: {{ $brl($price->totalCents) }}</p>
@elseif($price->isInstallments())
    <p class="price-total">Investimento total: {{ $brl($price->totalCents) }}</p>
@endif
