<x-email.plain>
Olá, {!! $evaluation->respondent_name !!},

A {!! $tenantBrand['name'] !!} gostaria de ouvir a sua avaliação sobre o nosso trabalho{!! $evaluation->company ? ' com '.$evaluation->company->name : '' !!} no ciclo {!! $evaluation->cycleLabel() !!}. Leva cerca de 2 minutos.

{!! $evaluation->publicUrl() !!}

O link é pessoal, aceita uma resposta e vale até {!! $evaluation->expires_at?->timezone(config('app.timezone'))->format('d/m/Y') !!}.
</x-email.plain>
