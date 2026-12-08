<x-email.layout :title="$subjectLine">
    <x-email.title>{{ $subjectLine }}</x-email.title>
    @foreach (preg_split('/\n{2,}/', trim($bodyText)) as $paragraph)
        <x-email.text>{!! nl2br(e($paragraph)) !!}</x-email.text>
    @endforeach
    <x-email.text muted>Mensagem enviada pela {{ $tenantBrand['legal_name'] }} sobre o processo de contratação da sua empresa.</x-email.text>
</x-email.layout>
