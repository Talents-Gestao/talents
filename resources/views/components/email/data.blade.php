@props([
    'title' => null,
    'rows' => [],
])
{{--
    Bloco de dados: título de seção em caixa alta, na cor da marca, e tabela de duas colunas (rótulo cinza em caixa alta
    sobre fundo levemente cinza, valor em negrito), com bordas finas. `rows`: lista de ['label' => ..., 'value' => ...];
    linhas sem valor não aparecem (nada de campo vazio).
--}}
@php
    $palette = $tenantBrand['palette'];
    $visible = array_values(array_filter($rows, fn ($row) => filled($row['value'] ?? null)));
@endphp
@if ($visible !== [])
    @if ($title)
        <p style="margin: 24px 0 8px; font-family: Arial, Helvetica, sans-serif; font-size: 12px; line-height: 16px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: {{ $palette['primary_text'] }};">{{ $title }}</p>
    @endif
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width: 100%; margin: 0 0 24px; border-collapse: collapse; border: 1px solid {{ $palette['border'] }};">
        @foreach ($visible as $row)
            <tr>
                <td width="38%" valign="top" style="width: 38%; padding: 10px 12px; background-color: {{ $palette['muted_bg'] }}; border: 1px solid {{ $palette['border'] }}; font-family: Arial, Helvetica, sans-serif; font-size: 12px; line-height: 18px; letter-spacing: 0.5px; text-transform: uppercase; color: #4b5563;">{{ $row['label'] }}</td>
                <td valign="top" style="padding: 10px 12px; border: 1px solid {{ $palette['border'] }}; font-family: Arial, Helvetica, sans-serif; font-size: 14px; line-height: 20px; font-weight: bold; color: #1f2937; word-break: break-word;">{{ $row['value'] }}</td>
            </tr>
        @endforeach
    </table>
@endif
