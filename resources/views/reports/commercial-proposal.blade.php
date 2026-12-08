<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Proposta Comercial — {{ $proposal->code }}</title>
    <style>
        /*
         * Timbrado (idêntico ao anterior): moldura roxa, logo centralizado no topo, borboleta e rodapé com faixa roxa
         * em todas as páginas. O padding do body se repete em cada página no DomPDF e mantém o conteúdo
         * fora do cabeçalho e do rodapé fixos.
         */
        @page {
            margin: 8mm 10mm 10mm 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10pt;
            color: #1f2937;
            line-height: 1.5;
            margin: 0;
            padding: 24mm 12mm 42mm;
        }

        p {
            margin: 0;
        }

        /* Moldura roxa em todas as páginas */
        .page-frame {
            position: fixed;
            top: 5mm;
            left: 5mm;
            right: 5mm;
            bottom: 5mm;
            border: 1.5px solid {{ $tenantBrand['doc']['#4a2070'] }};
            z-index: 0;
        }

        /* Logo centralizado em todas as páginas */
        .header-fixed {
            position: fixed;
            top: 9mm;
            left: 0;
            right: 0;
            text-align: center;
            z-index: 5;
        }

        .header-fixed img {
            max-height: 46px;
            width: auto;
            display: inline-block;
        }

        /* Borboleta decorativa */
        .butterfly-decor {
            position: fixed;
            bottom: 22mm;
            right: 10mm;
            z-index: 2;
        }

        .butterfly-decor img {
            width: 72px;
            height: auto;
            opacity: 0.45;
        }

        .doc-main {
            position: relative;
            z-index: 3;
            width: 100%;
        }

        /* Rodapé fixo — tagline → contatos → banda */
        .footer-wrap {
            position: fixed;
            bottom: 7mm;
            left: 8mm;
            right: 8mm;
            width: auto;
            margin: 0;
            padding: 0;
            page-break-inside: avoid;
            z-index: 10;
        }

        .footer-tagline {
            text-align: center;
            font-size: 10.5px;
            font-weight: 700;
            color: {{ $tenantBrand['doc']['#4a2070'] }};
            margin: 0 0 3px;
            letter-spacing: 0.01em;
        }

        .footer-contacts {
            text-align: center;
            font-size: 7.5px;
            color: #64748b;
            margin: 0 0 5px;
            line-height: 1.4;
        }

        .footer-meta {
            text-align: center;
            font-size: 6.5px;
            color: #94a3b8;
            padding: 0 0 4px;
        }

        .footer-band {
            width: 100%;
            background: {{ $tenantBrand['doc']['#4a2070'] }};
            color: #fff;
            font-size: 9px;
            padding: 6px 0;
        }

        .footer-band table {
            width: 100%;
            border-collapse: collapse;
        }

        .footer-band td {
            vertical-align: middle;
            padding: 3px 12px;
            color: #fff;
            font-weight: bold;
        }

        .footer-band .col-left {
            text-align: left;
        }

        .footer-band .col-right {
            text-align: right;
        }

        /* Capa (1ª página): número, data e validade à direita; o logo vem do timbrado. */
        .cover-meta {
            text-align: right;
            font-size: 8pt;
            color: #6b7280;
            line-height: 1.6;
            margin: 0 0 6mm;
        }

        .cover-meta strong {
            color: #1f2937;
        }

        .cover-title {
            border-left: 3pt solid {{ $tenantBrand['doc']['#4a2070'] }};
            padding: 1mm 0 1mm 5mm;
            margin: 0 0 7mm;
        }

        h1 {
            font-size: 20pt;
            line-height: 1.15;
            font-weight: bold;
            color: {{ $tenantBrand['doc']['#4a2070'] }};
            margin: 0;
        }

        .cover-subtitle {
            font-size: 11pt;
            font-weight: bold;
            color: #374151;
            margin: 2mm 0 0;
        }

        .cover-prepared {
            font-size: 8.5pt;
            color: #6b7280;
            margin: 4mm 0 0;
        }

        .cover-client {
            font-size: 11.5pt;
            font-weight: bold;
            color: #1f2937;
            margin: 0.5mm 0 0;
        }

        /*
         * Destaque do preço (resumo do topo e bloco Investimento).
         * Hierarquia obrigatória: a parcela/mensalidade (.price-main) é o maior número do documento;
         * o total (.price-total) é linha de apoio FORA do card, depois da parcela, ≤ 40% do tamanho, peso normal, cinza.
         */
        .price-block {
            margin: 0 0 2mm;
            page-break-inside: avoid;
        }

        .price-summary {
            background: {{ $tenantBrand['doc']['#f7f4fa'] }};
            border: 0.75pt solid {{ $tenantBrand['doc']['#e4d8ef'] }};
            padding: 4mm 5mm;
        }

        .price-eyebrow {
            font-size: 8pt;
            font-weight: bold;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: {{ $tenantBrand['doc']['#4a2070'] }};
            margin: 0 0 1mm;
        }

        .price-main {
            font-size: 26pt;
            line-height: 1.15;
            font-weight: bold;
            color: {{ $tenantBrand['doc']['#4a2070'] }};
        }

        .price-main .price-unit {
            font-size: 12pt;
            font-weight: bold;
            color: {{ $tenantBrand['doc']['#4a2070'] }};
        }

        .price-sub {
            font-size: 10pt;
            color: #1f2937;
            margin: 1.5mm 0 0;
        }

        .price-total {
            font-size: 10pt;
            font-weight: normal;
            color: #6b7280;
            margin: 2mm 0 0 5mm;
        }

        /* Seções */
        .section {
            margin: 8mm 0 0;
        }

        h2.section-title {
            font-size: 11pt;
            font-weight: bold;
            color: {{ $tenantBrand['doc']['#4a2070'] }};
            margin: 0 0 3mm;
            padding: 0 0 1.5mm;
            border-bottom: 0.75pt solid {{ $tenantBrand['doc']['#e4d8ef'] }};
            page-break-after: avoid;
        }

        .section-text {
            font-size: 10pt;
            line-height: 1.55;
        }

        .muted {
            font-size: 9pt;
            color: #6b7280;
            margin: 0 0 3mm;
        }

        .keep {
            page-break-inside: avoid;
        }

        /* Listas */
        .pdf-list,
        .desc-bullets {
            margin: 1mm 0 2mm;
            padding: 0 0 0 5mm;
            font-size: 10pt;
            line-height: 1.5;
            list-style-type: disc;
        }

        .pdf-list li,
        .desc-bullets li {
            margin: 0 0 1.2mm;
            padding: 0;
        }

        .desc-bullets ul {
            margin: 1mm 0 1mm 4mm;
            padding: 0;
            list-style-type: circle;
        }

        .desc-paragraph {
            margin: 1.5mm 0 1.5mm;
            font-size: 10pt;
            line-height: 1.5;
        }

        /* Blocos de serviço */
        .service-block {
            page-break-inside: avoid;
            margin: 0 0 6mm;
        }

        table.service-heading {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 1.5mm;
        }

        table.service-heading td {
            vertical-align: baseline;
            padding: 0;
            font-size: 10pt;
            font-weight: bold;
            line-height: 1.35;
            color: #1f2937;
        }

        table.service-heading td.service-num {
            width: 7mm;
            color: {{ $tenantBrand['doc']['#4a2070'] }};
            white-space: nowrap;
        }

        table.service-heading td.service-value {
            text-align: right;
            white-space: nowrap;
            color: {{ $tenantBrand['doc']['#4a2070'] }};
            padding-left: 4mm;
        }

        /* Parcelada: o valor do item pode ser o próprio total (1 serviço) — sem negrito nem cor da marca. */
        table.service-heading td.service-value.is-plain {
            font-weight: normal;
            color: #374151;
        }

        .service-value .price-unit {
            font-size: 8pt;
        }

        .value-original {
            display: block;
            font-size: 8pt;
            font-weight: normal;
            color: #9ca3af;
            text-decoration: line-through;
        }

        .service-discount {
            font-size: 8.5pt;
            color: #047857;
            margin: 0 0 1.5mm 7mm;
        }

        .service-observation {
            font-size: 9.5pt;
            color: #374151;
            margin: 0 0 1.5mm 7mm;
            line-height: 1.5;
        }

        .service-observation strong {
            color: #1f2937;
        }

        .service-description {
            margin: 0 0 0 7mm;
        }

        /* Tabela do investimento */
        table.services {
            width: 100%;
            border-collapse: collapse;
            font-size: 10pt;
            margin: 0 0 4mm;
        }

        table.services th,
        table.services td {
            padding: 2.2mm 3mm;
            text-align: left;
            border-bottom: 0.5pt solid #e5e7eb;
        }

        table.services tr {
            page-break-inside: avoid;
        }

        table.services th {
            background: #f3f4f6;
            color: #374151;
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        table.services td.value,
        table.services th.value {
            text-align: right;
            white-space: nowrap;
        }

        table.services td .price-unit {
            font-size: 8.5pt;
            color: #4b5563;
        }

        table.services tr.total td {
            font-weight: bold;
            border-bottom: none;
            border-top: 0.75pt solid #9ca3af;
        }

        .price-card {
            background: {{ $tenantBrand['doc']['#f7f4fa'] }};
            border: 0.75pt solid {{ $tenantBrand['doc']['#e4d8ef'] }};
            padding: 5mm 6mm;
            page-break-inside: avoid;
        }

        .price-card .price-note {
            font-size: 9pt;
            color: #374151;
            margin: 2.5mm 0 0;
        }

        .conditions-card {
            background: #fafafa;
            border: 0.75pt solid #e5e7eb;
            padding: 4mm 5mm 2mm;
            page-break-inside: avoid;
        }

        .seller-line {
            margin: 6mm 0 0;
            font-size: 9pt;
            color: #6b7280;
        }

        .closing-text {
            margin: 6mm 0 0;
            font-size: 10pt;
            line-height: 1.6;
            page-break-inside: avoid;
        }
    </style>
</head>
<body>
    @php
        $brl = fn ($cents) => \App\Support\Commercial\ProposalPriceDisplay::brl((int) $cents);
        $price = $priceDisplay ?? \App\Support\Commercial\ProposalPriceDisplay::forProposal($proposal);
        $perMonth = '<span class="price-unit">/mês</span>';

        $paymentConditions = $proposal->paymentMethodPdfBullet();
        if ($paymentConditions === null && filled($settings->pdf_condicoes_pagamento)) {
            $paymentConditions = $settings->pdf_condicoes_pagamento;
        }
        $closingText = filled($settings->pdf_texto_encerramento)
            ? $settings->pdf_texto_encerramento
            : \App\Support\CommercialProposalPdfDefaults::defaultClosingText();

        $footerAddress = filled($settings->company_address)
            ? trim((string) $settings->company_address)
            : ($tenantBrand['is_default'] ? 'Av. Fernão Dias Paes Leme, 1300 – Centro – Várzea Paulista – SP' : '');

        if (filled($settings->company_city_state) && ! str_contains($footerAddress, (string) $settings->company_city_state)) {
            $footerAddress .= ' – '.$settings->company_city_state;
        }

        $footerEmail = filled($settings->company_email)
            ? trim((string) $settings->company_email)
            : (string) ($tenantBrand['contact_email'] ?? '');

        $footerWebsite = (string) ($tenantBrand['website'] ?? '');

        // Condições de pagamento numa lista só: forma de pagamento (pela regra de destaque) + método + permanência + validade.
        $paymentConditionItems = [];
        if ($price->isRecurring()) {
            $paymentConditionItems[] = 'Pagamento mensal de '.$brl($price->monthlyCents).' durante '.$price->monthsLabel().'.';
        } elseif ($price->isInstallments()) {
            $paymentConditionItems[] = $price->hasUnevenFirstInstallment()
                ? 'Pagamento em '.$price->installmentsCount.' parcelas: a 1ª de '.$brl($price->firstInstallmentCents).' e as demais de '.$brl($price->installmentCents).'.'
                : 'Pagamento em '.$price->installmentsCount.'x de '.$brl($price->installmentCents).'.';
        }
        if (filled($paymentConditions)) {
            foreach (preg_split('/\r?\n/', (string) $paymentConditions) as $line) {
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }
                // Itens da lista terminam em ponto (o texto do método vem com «;» de quando era um parágrafo).
                $body = rtrim(ltrim((string) preg_replace('/^[•\-]\s*/u', '', $trimmed)), " ;");
                if ($body !== '') {
                    $paymentConditionItems[] = preg_match('/[.!?:]$/u', $body) ? $body : $body.'.';
                }
            }
        }
        if ($proposal->include_minimum_stay ?? true) {
            $stay = \App\Support\CommercialProposalPdfDefaults::defaultMinimumStayCondition();
            $paymentConditionItems[] = ltrim((string) preg_replace('/^[•\-]\s*/u', '', $stay));
        }
        $paymentConditionItems[] = 'Prazo de validade desta proposta: '.($settings->pdf_validade_dias ?? 7).' dias.';

        $visibleOptionalSections = array_values(array_filter(
            $optionalSections ?? [],
            static fn ($section): bool => filled(trim((string) ($section['label'] ?? '')))
                || filled(trim((string) ($section['text'] ?? '')))
        ));
    @endphp

    {{-- Timbrado (igual ao anterior): moldura, logo centralizado e borboleta em todas as páginas --}}
    <div class="page-frame"></div>

    <div class="header-fixed">
        @if($logoBase64 || ! $tenantBrand['is_default'])
            @include('reports.partials.brand-logo', ['logo' => $logoBase64])
        @endif
    </div>

    @if(!empty($butterflyBase64))
        <div class="butterfly-decor">
            <img src="{{ $butterflyBase64 }}" alt="">
        </div>
    @endif

    <main class="doc-main">
        {{-- Capa --}}
        <p class="cover-meta">
            Proposta nº <strong>{{ $proposal->code }}</strong><br>
            Data: <strong>{{ optional($proposal->created_at)->format('d/m/Y') }}</strong><br>
            Válida até: <strong>{{ $validityDate->format('d/m/Y') }}</strong>
        </p>

        <div class="cover-title">
            <h1>Proposta Comercial</h1>
            @if($proposal->pdf_subtitle)
                <p class="cover-subtitle">{{ $proposal->pdf_subtitle }}</p>
            @endif
            <p class="cover-prepared">Preparada para</p>
            <p class="cover-client">{{ $proposal->client_name }}</p>
        </div>

        {{-- Resumo do topo: mesma regra de destaque do bloco Investimento --}}
        <div class="price-block">
            <div class="price-summary">
                <p class="price-eyebrow">Investimento</p>
                @include('reports.partials.commercial-proposal-price-main')
            </div>
            @include('reports.partials.commercial-proposal-price-total')
        </div>

        {{-- Sem número de colaboradores (0 ou vazio), a seção não aparece. --}}
        @if(($proposal->include_publico_atendido ?? true) && (int) $proposal->employee_count > 0)
            <div class="section keep">
                <h2 class="section-title">Público Atendido</h2>
                <p class="section-text">Serão contemplados {{ number_format((int) $proposal->employee_count, 0, ',', '.') }} colaboradores.</p>
            </div>
        @endif

        @if($proposal->pdf_objetivo)
            <div class="section keep">
                <h2 class="section-title">Objetivo</h2>
                <p class="section-text">{!! nl2br(e($proposal->pdf_objetivo)) !!}</p>
            </div>
        @endif

        <div class="section">
            @if(empty($services))
                <h2 class="section-title">Serviços</h2>
                <p class="muted">Nenhum serviço selecionado nesta proposta.</p>
            @else
                @foreach($services as $index => $line)
                    @php
                        $lineValue = (int) ($line['value_cents'] ?? 0);
                        $lineDiscount = (int) ($line['discount_cents'] ?? 0);
                    @endphp
                    {{-- O título da seção vai junto do 1º serviço para não ficar sozinho no fim da página. --}}
                    <div class="service-block">
                        @if($loop->first)
                            <h2 class="section-title">Serviços</h2>
                        @endif
                        <table class="service-heading">
                            <tr>
                                <td class="service-num">{{ $index + 1 }}.</td>
                                <td class="service-label">{{ $line['label'] }}</td>
                                <td class="service-value{{ $price->isInstallments() ? ' is-plain' : '' }}">
                                    @if($price->isRecurring())
                                        {{ $brl($price->lineCents($lineValue)) }} {!! $perMonth !!}
                                    @else
                                        @if($lineDiscount > 0)
                                            <span class="value-original">{{ $brl((int) ($line['subtotal_cents'] ?? $lineValue)) }}</span>
                                        @endif
                                        {{ $brl($lineValue) }}
                                    @endif
                                </td>
                            </tr>
                        </table>
                        @if(! $price->isRecurring() && $lineDiscount > 0)
                            <p class="service-discount">Desconto de {{ $brl($lineDiscount) }} aplicado.</p>
                        @endif
                        @if(!empty($line['observation']))
                            <p class="service-observation">
                                <strong>Observação:</strong><br>
                                {!! nl2br(e($line['observation'])) !!}
                            </p>
                        @endif
                        @if(!empty($line['description']))
                            <div class="service-description">
                                @include('reports.partials.description-text', ['text' => $line['description']])
                            </div>
                        @endif
                    </div>
                @endforeach
            @endif
        </div>

        {{-- Investimento: tabela + card de destaque (mesma regra do topo), sem quebra no meio --}}
        <div class="section keep">
            <h2 class="section-title">Investimento</h2>
            @if(!empty($services))
                <table class="services">
                    <thead>
                        <tr>
                            <th style="width: 68%;">Serviço</th>
                            <th class="value" style="width: 32%;">{{ $price->isRecurring() ? 'Valor mensal' : 'Valor' }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($services as $line)
                            <tr>
                                <td>{{ $line['label'] }}</td>
                                <td class="value">
                                    @if($price->isRecurring())
                                        {{ $brl($price->lineCents((int) ($line['value_cents'] ?? 0))) }} {!! $perMonth !!}
                                    @else
                                        {{ $brl($line['value_cents'] ?? 0) }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        @if($price->isRecurring())
                            @if(count($services) > 1)
                                <tr class="total">
                                    <td>Total mensal</td>
                                    <td class="value">{{ $brl($price->monthlyCents) }} {!! $perMonth !!}</td>
                                </tr>
                            @endif
                        @elseif(! $price->isInstallments())
                            {{-- Com parcelas, o total só aparece como linha de apoio depois do card (nunca em linha de destaque). --}}
                            <tr class="total">
                                <td>Honorário Total</td>
                                <td class="value">{{ $brl($price->totalCents) }}</td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            @endif

            <div class="price-block">
                <div class="price-card">
                    @if(! $price->isRecurring() && ! $price->isInstallments())
                        <p class="price-eyebrow">Investimento total</p>
                    @endif
                    @include('reports.partials.commercial-proposal-price-main')
                    @if($price->isRecurring())
                        <p class="price-note">Serviço recorrente: o acompanhamento acontece ao longo de todo o período contratado, com pagamento mensal durante a vigência.</p>
                    @endif
                </div>
                @include('reports.partials.commercial-proposal-price-total')
            </div>
        </div>

        @if(count($visibleOptionalSections) > 0)
            <div class="section">
                @foreach($visibleOptionalSections as $index => $section)
                    <div class="service-block">
                        @if($loop->first)
                            <h2 class="section-title">Projetos e serviços complementares</h2>
                            <p class="muted">
                                Os itens abaixo não estão inclusos no investimento acima e poderão ser contratados conforme a necessidade da empresa.
                            </p>
                        @endif
                        <table class="service-heading">
                            <tr>
                                <td class="service-num">{{ $index + 1 }}.</td>
                                <td class="service-label">{{ $section['label'] }}</td>
                            </tr>
                        </table>
                        @if(filled(trim((string) ($section['text'] ?? ''))))
                            <div class="service-description">
                                @include('reports.partials.description-text', ['text' => $section['text']])
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        <div class="section keep">
            <h2 class="section-title">Condições de Pagamento</h2>
            <div class="conditions-card">
                <ul class="pdf-list">
                    @foreach($paymentConditionItems as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            </div>
        </div>

        @if(filled($proposal->notes))
            <div class="section keep">
                <h2 class="section-title">Observações</h2>
                <p class="section-text">{!! nl2br(e($proposal->notes)) !!}</p>
            </div>
        @endif

        @if($proposal->seller)
            <p class="seller-line">
                <strong>Vendedor responsável:</strong> {{ $proposal->seller->name }}
            </p>
        @endif

        @if($closingText)
            <div class="closing-text">
                {!! nl2br(e($closingText)) !!}
            </div>
        @endif
    </main>

    {{-- Rodapé do timbrado (igual ao anterior). «Página X de Y» é carimbado discreto na linha .footer-meta, à direita, pelo CommercialProposalPdfService. --}}
    <div class="footer-wrap">
        @if ($tenantBrand['is_default'])
            <p class="footer-tagline">Conectando Talentos e Transformando Negócios.</p>
        @endif
        <p class="footer-contacts">
            {{ implode(' | ', array_filter([$footerAddress, $footerEmail, $footerWebsite], 'filled')) }}
        </p>
        <div class="footer-meta">
            Proposta {{ $proposal->code }} — gerada em {{ now()->format('d/m/Y H:i') }}
        </div>
        <div class="footer-band">
            <table>
                <tr>
                    <td class="col-left">{{ $tenantBrand['is_default'] ? 'WhatsApp (11) 3109-6837' : '' }}</td>
                    <td class="col-right">{{ $footerEmail }}</td>
                </tr>
            </table>
        </div>
    </div>
</body>
</html>
