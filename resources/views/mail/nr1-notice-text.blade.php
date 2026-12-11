@php
    // Versão texto: valores crus (sem escape de HTML), para o link não virar «&amp;».
    $leadText = collect($lead)->pluck('text')->implode('');
    $visibleRows = array_values(array_filter($rows, fn ($row) => filled($row['value'] ?? null)));
@endphp
<x-email.plain>
{!! $heading !!}

Olá,

{!! $leadText !!}

@if ($visibleRows !== [])
@if ($section)
{!! mb_strtoupper($section) !!}
@endif
@foreach ($visibleRows as $row)
{!! $row['label'] !!}: {!! $row['value'] !!}
@endforeach

@endif
{!! $actionLabel !!}: {!! $actionUrl !!}
</x-email.plain>
