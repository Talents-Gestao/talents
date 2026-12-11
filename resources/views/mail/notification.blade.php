{{-- E-mail das Notifications (MailMessage): as mesmas linhas e o mesmo botão, no layout único. --}}
@php($heading = preg_replace('/^Talents — /u', '', (string) $subject))
<x-email.layout :title="$heading">
    <x-email.title>{{ $heading }}</x-email.title>
    <x-email.text>{{ $greeting ?? 'Olá,' }}</x-email.text>
    @foreach ($introLines as $line)
        <x-email.text>{{ $line }}</x-email.text>
    @endforeach
    @isset($actionText)
        <x-email.button :href="$actionUrl">{{ $actionText }}</x-email.button>
    @endisset
    @foreach ($outroLines as $line)
        <x-email.text muted>{{ $line }}</x-email.text>
    @endforeach
    @if (filled($salutation))
        <x-email.text muted>{!! nl2br(e($salutation)) !!}</x-email.text>
    @endif
</x-email.layout>
