<x-email.layout :title="$subjectLine">
    <x-email.title>{{ $subjectLine }}</x-email.title>
    @foreach (preg_split('/\n{2,}/', trim($bodyText)) as $paragraph)
        <x-email.text>{!! preg_replace('~(https?://\S+)~', '<a href="$1" style="color: #632a7e; text-decoration: underline; word-break: break-all;">$1</a>', nl2br(e($paragraph))) !!}</x-email.text>
    @endforeach
    <x-email.text muted>Pesquisa de acompanhamento da Talents Gestão de Pessoas. O link é individual; não o encaminhe.</x-email.text>
</x-email.layout>
