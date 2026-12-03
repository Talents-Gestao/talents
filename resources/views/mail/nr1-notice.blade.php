@php
    // Frase de abertura em partes: o que vem marcado como `strong` (empresa, campanha) sai em negrito; tudo escapado.
    $leadHtml = collect($lead)->map(fn (array $part) => ! empty($part['strong']) ? '<strong>'.e($part['text']).'</strong>' : e($part['text']))->implode('');
@endphp
<x-email.layout :title="$heading" :preheader="$noticeBody">
    <x-email.title>{{ $heading }}</x-email.title>
    <x-email.text>Olá,</x-email.text>
    <x-email.text>{!! $leadHtml !!}</x-email.text>
    <x-email.data :title="$section" :rows="$rows" />
    <x-email.button :href="$actionUrl">{{ $actionLabel }}</x-email.button>
</x-email.layout>
