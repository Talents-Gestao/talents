<x-email.plain>
{!! $greeting ?? 'Olá,' !!}

@foreach ($introLines as $line)
{!! $line !!}

@endforeach
@isset($actionText)
{!! $actionText !!}: {!! $actionUrl !!}

@endisset
@foreach ($outroLines as $line)
{!! $line !!}

@endforeach
@if (filled($salutation))
{!! $salutation !!}
@endif
</x-email.plain>
