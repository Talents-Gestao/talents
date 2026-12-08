<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 16mm 14mm 18mm 14mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: {{ $tenantBrand['doc']['#2a1042'] }}; }
        h1 { font-size: 16px; color: {{ $tenantBrand['doc']['#4a2070'] }}; margin: 0 0 4px; }
        h2 { font-size: 12px; margin: 16px 0 6px; color: {{ $tenantBrand['doc']['#4a2070'] }}; }
        h3 { font-size: 11px; margin: 10px 0 3px; color: {{ $tenantBrand['doc']['#4a2070'] }}; }
        p { margin: 0 0 6px; }
        .muted { color: #666; font-size: 9.5px; }
        .header { text-align: center; margin-bottom: 10px; }
        .header img { max-height: 48px; width: auto; }
        .box { margin: 10px 0; padding: 8px 10px; border: 1px solid #ddd; background: {{ $tenantBrand['doc']['#f9f6fc'] }}; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #ddd; padding: 5px; text-align: left; vertical-align: top; }
        th { background: {{ $tenantBrand['doc']['#f5f0fa'] }}; font-size: 9.5px; }
        td.num, th.num { width: 7%; text-align: center; }
        td.opt, th.opt { width: 6%; text-align: center; }
        tr { page-break-inside: avoid; }
        .scale td { text-align: center; font-size: 9.5px; }
        .scale td b { display: block; font-size: 11px; color: {{ $tenantBrand['doc']['#4a2070'] }}; }
        .dimension { page-break-inside: auto; }
        .dimension h2 { page-break-after: avoid; }
    </style>
</head>
<body>
    {{-- A paginação («Página X de Y») é desenhada pelo Nr1QuestionnairePdf no rodapé de cada página. --}}
    @if(!empty($logoBase64) || ! $tenantBrand['is_default'])
        <div class="header">
            @include('reports.partials.brand-logo', ['logo' => $logoBase64])
        </div>
    @endif

    <h1>{{ $title }}</h1>
    <p class="muted">Instrumento {{ $tenantBrand['name'] }} NR-1 · {{ $total }} afirmações em {{ count($dimensions) }} dimensões · Versão do instrumento: {{ $versionLabel }}</p>

    <h2>Instruções ao respondente</h2>
    <h3>Objetivo</h3>
    <p>Esta pesquisa busca entender como é o dia a dia de trabalho, para apoiar ações de prevenção e melhoria da organização do trabalho. Não existem respostas certas ou erradas.</p>
    <h3>Sigilo</h3>
    <p>Suas respostas são confidenciais e só aparecem agrupadas. Não coletamos nome, e-mail nem outra identificação pessoal.</p>
    <h3>Como responder</h3>
    <p>São {{ $total }} afirmações. Escolha a opção que melhor descreve a sua experiência, de <strong>{{ reset($scales)[1] ?? 'Nunca' }}</strong> a <strong>{{ reset($scales)[5] ?? 'Sempre' }}</strong>.</p>
    <div class="box">
        <strong>Orientação NR-1.</strong> A NR-1 prevê a gestão dos fatores psicossociais relacionados ao trabalho. Esta pesquisa faz parte desse cuidado e não avalia pessoas: ela olha para as condições de trabalho do grupo.
    </div>

    @foreach($scales as $scale => $labels)
        <h3>{{ $scale === 'agreement' ? 'Escala de concordância (1 a 5)' : 'Escala de frequência (1 a 5)' }}</h3>
        <table class="scale">
            <tr>
                @foreach($labels as $value => $label)
                    <td><b>{{ $value }}</b>{{ $label }}</td>
                @endforeach
            </tr>
        </table>
    @endforeach

    @foreach($dimensions as $dimension)
        <div class="dimension">
            <h2>{{ $dimension['title'] }}</h2>
            <table>
                <thead>
                    <tr>
                        <th class="num">Nº</th>
                        <th>Afirmação</th>
                        @foreach(range(1, 5) as $value)
                            <th class="opt">{{ $value }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($dimension['items'] as $item)
                        <tr>
                            <td class="num">{{ $item['number'] }}</td>
                            <td>{{ $item['body'] }}</td>
                            @foreach(range(1, 5) as $value)
                                <td class="opt">&#9675;</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach
</body>
</html>
