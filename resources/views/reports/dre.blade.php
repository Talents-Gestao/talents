<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>DRE gerencial · {{ $report['period']['title'] }}</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; }
        .brand { font-size: 11px; font-weight: bold; color: {{ $tenantBrand['doc']['632a7e'] }}; }
        h1 { font-size: 16px; color: {{ $tenantBrand['doc']['632a7e'] }}; margin: 2px 0 2px; }
        h2 { font-size: 12px; color: {{ $tenantBrand['doc']['632a7e'] }}; margin: 16px 0 6px; border-bottom: 1px solid #e2e8f0; padding-bottom: 3px; }
        .muted { color: #64748b; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 3px 6px; }
        thead th { background: #f1f5f9; color: #334155; font-weight: bold; text-align: right; border-bottom: 1px solid #cbd5e1; }
        thead th.left, td.left, th.left { text-align: left; }
        td { text-align: right; border-bottom: 1px solid #f1f5f9; }
        tr.group td, tr.group th { font-weight: bold; }
        tr.subtotal td, tr.subtotal th { font-weight: bold; background: {{ $tenantBrand['doc']['f5f0fa'] }}; border-top: 1px solid #cbd5e1; }
        tr.child td, tr.child th { color: #475569; }
        tr.child th { padding-left: 18px; font-weight: normal; }
        .neg { color: #b91c1c; }
        .cards td { text-align: left; border: 1px solid #e2e8f0; padding: 6px 8px; width: 25%; vertical-align: top; }
        .cards .value { font-size: 13px; font-weight: bold; }
        .note { margin-top: 14px; font-size: 9px; color: #475569; border-left: 3px solid {{ $tenantBrand['doc']['632a7e'] }}; padding-left: 6px; }
    </style>
</head>
<body>
    @if (! empty($logo))
        <img src="{{ $logo }}" alt="{{ $tenantBrand['name'] }}" style="height: 34px; margin-bottom: 6px;">
    @endif
    <div class="brand">{{ $tenantBrand['legal_name'] ?? $tenantBrand['name'] }}</div>
    <h1>DRE gerencial · {{ $report['period']['title'] }}</h1>
    <div class="muted">Período: {{ $report['period']['range'] }} · Gerado em {{ $generatedAt }}</div>

    <h2>Demonstração do resultado</h2>
    <table>
        <thead>
            <tr>
                <th class="left">Linha</th>
                <th>Valor</th>
                <th>AV%</th>
                <th>{{ $report['period']['mode'] === 'month' ? 'Mês anterior' : 'Ano anterior' }}</th>
                <th>AH%</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($report['statement'] as $row)
                <tr class="{{ $row['kind'] === 'subtotal' ? 'subtotal' : 'group' }}">
                    <th class="left">{{ $row['label'] }}</th>
                    <td class="{{ $row['negative'] ? 'neg' : '' }}">{{ $row['amount'] }}</td>
                    <td>{{ $row['av'] }}</td>
                    <td>{{ $row['base_amount'] }}</td>
                    <td>{{ $row['ah'] }}</td>
                </tr>
                @foreach ($row['children'] as $child)
                    <tr class="child">
                        <th class="left">{{ $child['label'] }}</th>
                        <td>{{ $child['amount'] }}</td>
                        <td>{{ $child['av'] }}</td>
                        <td></td>
                        <td></td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
    <div class="muted" style="margin-top: 3px;">
        AV% sobre a receita líquida · AH% sobre {{ $report['period']['base_title'] }} ({{ $report['period']['base_range'] }})
    </div>

    <h2>Indicadores</h2>
    <table class="cards">
        @foreach (array_chunk($report['indicators']['cards'], 4) as $chunk)
            <tr>
                @foreach ($chunk as $card)
                    <td>
                        <div class="muted">{{ $card['label'] }}</div>
                        <div class="value {{ $card['negative'] ? 'neg' : '' }}">{{ $card['value'] }}</div>
                        <div class="muted" style="font-size: 8px;">{{ $card['hint'] }}</div>
                    </td>
                @endforeach
            </tr>
        @endforeach
    </table>

    <h2>Receita por linha de serviço</h2>
    <table>
        <thead>
            <tr><th class="left">Linha de serviço</th><th>Receita</th><th>% da receita bruta</th></tr>
        </thead>
        <tbody>
            @foreach ($report['revenue_by_line']['rows'] as $line)
                <tr><th class="left" style="font-weight: normal;">{{ $line['label'] }}</th><td>{{ $line['amount'] }}</td><td>{{ $line['share'] }}</td></tr>
            @endforeach
            <tr class="subtotal"><th class="left">Receita bruta</th><td>{{ $report['revenue_by_line']['total'] }}</td><td></td></tr>
        </tbody>
    </table>

    <div class="note">{{ $report['note'] }}</div>
</body>
</html>
