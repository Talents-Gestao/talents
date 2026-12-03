<?php

declare(strict_types=1);

namespace Tests\Feature\Admin\Commercial;

use App\Models\CommercialProposal;
use App\Models\CommercialSale;
use App\Models\CommercialSaleInstallment;
use App\Models\CommercialSetting;
use App\Models\FinancePaymentMethod;
use App\Models\User;
use App\Services\Commercial\CommercialProposalServiceLines;
use App\Services\CommercialProposalPdfService;
use App\Support\Commercial\ProposalPriceDisplay;
use App\Support\CommercialProposalPdfOptionalSections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Destaque do preço no PDF da proposta: recorrente destaca o mensal, parcelada destaca as parcelas,
 * demais destacam o total; o total do período/parcelado aparece discreto. Só apresentação.
 */
class ProposalPdfPriceHighlightTest extends TestCase
{
    use RefreshDatabase;

    private function proposal(array $attrs = []): CommercialProposal
    {
        $pix = FinancePaymentMethod::query()->where('slug', 'pix')->firstOrFail();

        return CommercialProposal::query()->create(array_merge([
            'code' => 'PROP-PRICE-'.uniqid(),
            'client_name' => 'Cliente Destaque',
            'employee_count' => 10,
            'total_final_cents' => 900_000,
            'is_closed' => false,
            'payment_method_id' => $pix->id,
            'payment_method' => 'pix',
            'payment_method_label' => $pix->name,
        ], $attrs));
    }

    private function recurring(array $attrs = []): CommercialProposal
    {
        return $this->proposal(array_merge([
            'is_recurring' => true,
            'recurring_months' => 6,
            'recurring_monthly_cents' => 150_000,
        ], $attrs));
    }

    private function render(CommercialProposal $proposal, ?array $services = null, array $optionalSections = []): string
    {
        $settings = CommercialSetting::current();

        return view('reports.commercial-proposal', [
            'proposal' => $proposal->fresh()->load('seller'),
            'settings' => $settings,
            'logoBase64' => '',
            'services' => $services ?? CommercialProposalServiceLines::forProposal($proposal->fresh(), $settings),
            'optionalSections' => $optionalSections,
            'validityDate' => now()->addDays(7),
        ])->render();
    }

    /**
     * @return list<string> textos dos destaques (classe price-main) sem tags
     */
    private function highlights(string $html): array
    {
        preg_match_all('~class="price-main">(.*?)</p>~s', $html, $m);

        return array_map(fn ($h) => trim((string) preg_replace('/\s+/', ' ', strip_tags($h))), $m[1]);
    }

    /**
     * @return list<string>
     */
    private function discreetTotals(string $html): array
    {
        preg_match_all('~class="price-total">(.*?)</p>~s', $html, $m);

        return array_map(fn ($h) => trim(strip_tags($h)), $m[1]);
    }

    public function test_recurring_proposal_highlights_monthly_value_and_keeps_total_discreet(): void
    {
        $html = $this->render($this->recurring());

        // Resumo do topo e bloco Investimento: destaque é o mensal, nunca o total.
        $this->assertSame(['R$ 1.500,00 /mês', 'R$ 1.500,00 /mês'], $this->highlights($html));
        $this->assertSame(2, substr_count($html, '<p class="price-sub">durante 6 meses</p>'));
        $this->assertSame(
            ['Investimento total no período: R$ 9.000,00', 'Investimento total no período: R$ 9.000,00'],
            $this->discreetTotals($html),
        );

        // Serviços e tabela: valor mensal por item; o total do período não aparece fora do bloco discreto.
        $this->assertStringContainsString('Valor mensal</th>', $html);
        $this->assertMatchesRegularExpression('~<td class="value">\s*R\$ 1\.500,00 <span class="price-unit">/mês</span>~', $html);
        $this->assertSame(2, substr_count($html, 'R$ 9.000,00'));
        $this->assertStringNotContainsString('Honorário Total', $html);

        // Condições de pagamento seguem a mesma regra.
        $this->assertStringContainsString('<li>Pagamento mensal de R$ 1.500,00 durante 6 meses.</li>', $html);
    }

    public function test_recurring_without_monthly_value_shows_total_divided_by_months_without_saving(): void
    {
        $proposal = $this->recurring(['recurring_monthly_cents' => null, 'total_final_cents' => 720_000]);

        $price = ProposalPriceDisplay::forProposal($proposal);
        $this->assertTrue($price->isRecurring());
        $this->assertTrue($price->monthlyDerived);
        $this->assertSame(120_000, $price->monthlyCents);

        $html = $this->render($proposal, []);
        $this->assertSame('R$ 1.200,00 /mês', $this->highlights($html)[0]);
        $this->assertSame('Investimento total no período: R$ 7.200,00', $this->discreetTotals($html)[0]);

        // O PDF real também sai (com a linha do acompanhamento) e nada é gravado.
        $this->assertNotEmpty(app(CommercialProposalPdfService::class)->generate($proposal)->output());
        $this->assertNull($proposal->fresh()->recurring_monthly_cents);
        $this->assertSame(720_000, (int) $proposal->fresh()->total_final_cents);
    }

    /**
     * Ressalva obrigatória: com mensalidade ou parcelas, a parcela é o maior número do documento e o total
     * é menor (≤ 40%), peso normal, cinza, depois da parcela e nunca em card, faixa, título, cabeçalho ou tabela.
     */
    public function test_parcel_value_is_the_main_highlight_and_total_is_smaller_and_after_it(): void
    {
        $twoServices = [
            ['label' => 'Consultoria', 'observation' => null, 'value_cents' => 500_000, 'description' => null, 'discount_cents' => 0],
            ['label' => 'Treinamento', 'observation' => null, 'value_cents' => 400_000, 'description' => null, 'discount_cents' => 0],
        ];

        $installments = $this->proposal(['is_closed' => true]);
        $this->saleWithInstallments($installments, [300_000, 300_000, 300_000]);

        $cases = [
            'recorrente' => [$this->render($this->recurring()), 'R$ 1.500,00'],
            'parcelada' => [$this->render($installments, $twoServices), '3x de R$ 3.000,00'],
        ];

        foreach ($cases as $case => [$html, $parcel]) {
            $css = $this->stylesheet($html);
            $mainSize = $this->fontSizePt($css, '.price-main');
            $totalSize = $this->fontSizePt($css, '.price-total');

            // Parcela: maior tamanho de fonte de todo o documento, em negrito e na cor da marca.
            $this->assertGreaterThanOrEqual(26.0, $mainSize, $case);
            $this->assertSame($mainSize, max($this->allFontSizesPt($css)), "$case: nada pode ser maior que a parcela");
            $this->assertStringContainsString('font-weight: bold', $this->rule($css, '.price-main'), $case);
            $this->assertStringContainsString('color: #4a2070', $this->rule($css, '.price-main'), $case);

            // Total: no máximo ~40% da parcela, peso normal, cinza.
            $this->assertLessThan($mainSize, $totalSize, $case);
            $this->assertLessThanOrEqual(0.4 * $mainSize, $totalSize, $case);
            $this->assertStringContainsString('font-weight: normal', $this->rule($css, '.price-total'), $case);
            $this->assertStringContainsString('color: #6b7280', $this->rule($css, '.price-total'), $case);

            $xpath = $this->xpath($html);
            $mains = $xpath->query('//*[contains(concat(" ", @class, " "), " price-main ")]');
            $totals = $xpath->query('//*[contains(concat(" ", @class, " "), " price-total ")]');
            $this->assertSame(2, $mains->length, $case);
            $this->assertSame(2, $totals->length, $case);

            foreach ([0, 1] as $i) {
                $this->assertStringContainsString($parcel, $mains->item($i)->textContent, $case);

                // O total vem DEPOIS da parcela, no documento.
                $mainPos = (int) $xpath->evaluate('count(preceding::*)', $mains->item($i));
                $totalPos = (int) $xpath->evaluate('count(preceding::*)', $totals->item($i));
                $this->assertGreaterThan($mainPos, $totalPos, "$case: total antes da parcela");

                // Nunca dentro de card/faixa colorida, título, cabeçalho ou tabela.
                $wrappers = $xpath->query(
                    'ancestor::*[contains(@class, "price-summary") or contains(@class, "price-card")'
                    .' or self::h1 or self::h2 or self::h3 or self::th or self::thead or self::table]',
                    $totals->item($i),
                );
                $this->assertSame(0, $wrappers->length, "$case: total dentro de card, título ou tabela");
            }

            // O valor total só aparece nas linhas de apoio (nem capa, nem tabela, nem rodapé).
            foreach ($xpath->query('//text()[contains(., "R$ 9.000,00")]') as $node) {
                $this->assertStringContainsString('price-total', (string) $node->parentNode->getAttribute('class'), $case);
            }
            $this->assertStringNotContainsString('Honorário Total', $html, $case);
        }

        // Resumo lateral do formulário: mesma hierarquia (text-3xl = 30px na parcela; text-xs = 12px, 40%, no total, depois).
        $vue = (string) file_get_contents(resource_path('js/Pages/Admin/Commercial/Proposals/Form.vue'));
        foreach (['Investimento total no período:', 'Investimento total:'] as $label) {
            $totalAt = strpos($vue, $label);
            $this->assertNotFalse($totalAt);
            $parcelAt = strrpos(substr($vue, 0, $totalAt), 'text-3xl font-bold tabular-nums text-talents-700');
            $this->assertNotFalse($parcelAt, "parcela antes de «{$label}» no formulário");
            $lineStart = strrpos(substr($vue, 0, $totalAt), '<p ');
            $this->assertStringContainsString('text-xs font-normal tabular-nums text-slate-500', substr($vue, $lineStart, $totalAt - $lineStart));
        }
    }

    private function stylesheet(string $html): string
    {
        preg_match('~<style>(.*?)</style>~s', $html, $m);

        return (string) preg_replace('~/\*.*?\*/~s', '', $m[1] ?? '');
    }

    private function rule(string $css, string $selector): string
    {
        $this->assertSame(1, preg_match('~(?:^|\})\s*'.preg_quote($selector, '~').'\s*\{([^}]*)\}~', $css, $m), "regra {$selector}");

        return $m[1];
    }

    private function fontSizePt(string $css, string $selector): float
    {
        $this->assertSame(1, preg_match('~font-size:\s*([\d.]+)pt~', $this->rule($css, $selector), $m), "font-size em pt de {$selector}");

        return (float) $m[1];
    }

    /**
     * @return list<float>
     */
    private function allFontSizesPt(string $css): array
    {
        preg_match_all('~font-size:\s*([\d.]+)(pt|px)~', $css, $m, PREG_SET_ORDER);

        return array_map(fn ($x) => $x[2] === 'px' ? (float) $x[1] * 0.75 : (float) $x[1], $m);
    }

    private function xpath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new \DOMXPath($dom);
    }

    public function test_non_recurring_proposal_keeps_total_highlighted(): void
    {
        $html = $this->render($this->proposal(), [[
            'label' => 'Consultoria',
            'observation' => null,
            'value_cents' => 900_000,
            'description' => null,
            'discount_cents' => 0,
        ]]);

        $this->assertSame(['R$ 9.000,00', 'R$ 9.000,00'], $this->highlights($html));
        $this->assertSame([], $this->discreetTotals($html));
        $this->assertStringContainsString('Honorário Total', $html);
        $this->assertStringNotContainsString('/mês', $html);
        $this->assertDoesNotMatchRegularExpression('/\d+x de R\$/', $html);
    }

    public function test_installment_sale_highlights_installments_and_keeps_total_discreet(): void
    {
        $proposal = $this->proposal(['is_closed' => true]);
        $this->saleWithInstallments($proposal, [300_000, 300_000, 300_000]);

        $html = $this->render($proposal, [[
            'label' => 'Consultoria',
            'observation' => null,
            'value_cents' => 900_000,
            'description' => null,
            'discount_cents' => 0,
        ]]);

        $this->assertSame(['3x de R$ 3.000,00', '3x de R$ 3.000,00'], $this->highlights($html));
        $this->assertSame(
            ['Investimento total: R$ 9.000,00', 'Investimento total: R$ 9.000,00'],
            $this->discreetTotals($html),
        );
        $this->assertStringContainsString('<li>Pagamento em 3x de R$ 3.000,00.</li>', $html);

        // Com um serviço só, o valor do item é o próprio total: sai sem negrito nem cor da marca, e sem linha de total na tabela.
        $this->assertStringContainsString('<td class="service-value is-plain">', $html);
        $this->assertStringNotContainsString('Honorário Total', $html);
    }

    public function test_uneven_installments_show_first_installment_and_ignore_cancelled_or_mismatched_sales(): void
    {
        $proposal = $this->proposal(['total_final_cents' => 1_000_000]);
        $sale = $this->saleWithInstallments($proposal, [333_334, 333_333, 333_333]);

        $price = ProposalPriceDisplay::forProposal($proposal);
        $this->assertTrue($price->isInstallments());
        $this->assertTrue($price->hasUnevenFirstInstallment());
        $this->assertSame(333_333, $price->installmentCents);
        $this->assertSame(333_334, $price->firstInstallmentCents);

        // Total da proposta alterado depois da venda: não destaca parcelas que não somam o total.
        $proposal->update(['total_final_cents' => 1_200_000]);
        $this->assertSame(ProposalPriceDisplay::MODE_SINGLE, ProposalPriceDisplay::forProposal($proposal->fresh())->mode);

        // Venda cancelada não conta.
        $proposal->update(['total_final_cents' => 1_000_000]);
        $sale->update(['status' => CommercialSale::STATUS_CANCELADA]);
        $this->assertSame(ProposalPriceDisplay::MODE_SINGLE, ProposalPriceDisplay::forProposal($proposal->fresh())->mode);
    }

    public function test_optional_sections_are_still_respected(): void
    {
        $settings = CommercialSetting::current();
        $with = $this->recurring([
            'pdf_optional_sections' => [CommercialProposalPdfOptionalSections::KEY_ANALISE_SALARIAL => true],
        ]);
        $without = $this->recurring(['pdf_optional_sections' => null]);

        $htmlWith = $this->render($with, null, CommercialProposalPdfOptionalSections::forProposal($with, $settings));
        $htmlWithout = $this->render($without, null, CommercialProposalPdfOptionalSections::forProposal($without, $settings));

        $this->assertStringContainsString('Projetos e serviços complementares', $htmlWith);
        $this->assertStringContainsString('Análise Salarial', $htmlWith);
        $this->assertStringNotContainsString('Treinamentos e Desenvolvimento', $htmlWith);
        $this->assertStringNotContainsString('Projetos e serviços complementares', $htmlWithout);
    }

    public function test_pdf_keeps_previous_letterhead_around_new_content(): void
    {
        $proposal = $this->recurring(['client_name' => 'Empresa Capa Ltda.']);
        $html = view('reports.commercial-proposal', [
            'proposal' => $proposal->fresh()->load('seller'),
            'settings' => CommercialSetting::current(),
            'logoBase64' => 'data:image/png;base64,TE9HTw==',
            'butterflyBase64' => 'data:image/png;base64,Qk9SQk9MRVRB',
            'services' => CommercialProposalServiceLines::forProposal($proposal->fresh()),
            'optionalSections' => [],
            'validityDate' => now()->addDays(7),
        ])->render();
        $css = $this->stylesheet($html);

        // Timbrado anterior: margens, moldura roxa, logo centralizado, borboleta e rodapé com faixa roxa.
        $this->assertStringContainsString('margin: 8mm 10mm 10mm 10mm;', $this->rule($css, '@page'));
        $this->assertStringContainsString('padding: 24mm 12mm 42mm;', $this->rule($css, 'body'));
        $this->assertStringContainsString('border: 1.5px solid #4a2070;', $this->rule($css, '.page-frame'));
        $this->assertStringContainsString('top: 9mm;', $this->rule($css, '.header-fixed'));
        $this->assertStringContainsString('text-align: center;', $this->rule($css, '.header-fixed'));
        $this->assertStringContainsString('bottom: 22mm;', $this->rule($css, '.butterfly-decor'));
        $this->assertStringContainsString('opacity: 0.45;', $this->rule($css, '.butterfly-decor img'));
        $this->assertStringContainsString('bottom: 7mm;', $this->rule($css, '.footer-wrap'));
        $this->assertStringContainsString('background: #4a2070;', $this->rule($css, '.footer-band'));

        $this->assertStringContainsString('<div class="page-frame"></div>', $html);
        $this->assertMatchesRegularExpression('~<div class="header-fixed">\s*<img src="data:image/png;base64,TE9HTw=="~', $html);
        $this->assertMatchesRegularExpression('~<div class="butterfly-decor">\s*<img src="data:image/png;base64,Qk9SQk9MRVRB"~', $html);
        $this->assertStringContainsString('<p class="footer-tagline">Conectando Talentos e Transformando Negócios.</p>', $html);
        $this->assertStringContainsString('Proposta '.$proposal->code.' — gerada em', $html);
        $this->assertStringContainsString('<td class="col-left">WhatsApp (11) 3109-6837</td>', $html);
        $this->assertStringNotContainsString('footer-name', $html);

        // Conteúdo novo entre cabeçalho e rodapé, com o destaque do valor mensal.
        $this->assertStringContainsString('<h1>Proposta Comercial</h1>', $html);
        $this->assertStringContainsString('Preparada para', $html);
        $this->assertStringContainsString('Empresa Capa Ltda.', $html);
        $this->assertStringContainsString('Proposta nº <strong>'.$proposal->code.'</strong>', $html);
        $this->assertStringContainsString('Válida até:', $html);
        $this->assertSame('R$ 1.500,00 /mês', $this->highlights($html)[0]);
        $this->assertStringContainsString('page-break-inside: avoid', $html);

        // «Página X de Y» é carimbado no PDF depois do render (o total de páginas só existe aí).
        $pdf = app(CommercialProposalPdfService::class)->generate($proposal);
        $canvas = $pdf->getDomPDF()->getCanvas();
        $this->assertGreaterThanOrEqual(1, $canvas->get_page_count());
        $this->assertNotEmpty($pdf->output());
    }

    public function test_publico_atendido_is_hidden_when_employee_count_is_zero(): void
    {
        $zero = $this->render($this->proposal(['employee_count' => 0, 'include_publico_atendido' => true]), []);
        $this->assertStringNotContainsString('Público Atendido', $zero);
        $this->assertStringNotContainsString('0 colaboradores', $zero);

        $some = $this->render($this->proposal(['employee_count' => 12, 'include_publico_atendido' => true]), []);
        $this->assertStringContainsString('Serão contemplados 12 colaboradores.', $some);
    }

    public function test_proposal_form_receives_price_display_for_summary(): void
    {
        $this->withoutVite();
        $admin = User::factory()->superAdmin()->create(['is_owner' => true]);
        $proposal = $this->recurring();

        $this->actingAs($admin)
            ->get(route('admin.comercial.propostas.index', ['form' => 'edit', 'proposal_id' => $proposal->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('formModal.proposal.price_display.mode', 'recurring')
                ->where('formModal.proposal.price_display.monthly_cents', 150_000)
                ->where('formModal.proposal.price_display.months', 6)
                ->where('formModal.proposal.price_display.total_cents', 900_000));
    }

    /**
     * @param  list<int>  $amounts
     */
    private function saleWithInstallments(CommercialProposal $proposal, array $amounts): CommercialSale
    {
        $sale = CommercialSale::query()->create([
            'code' => 'VEN-'.uniqid(),
            'proposal_id' => $proposal->id,
            'client_name' => $proposal->client_name,
            'total_cents' => array_sum($amounts),
            'payment_method' => 'cartao',
            'installments_count' => count($amounts),
            'status' => CommercialSale::STATUS_ABERTA,
            'sold_at' => now(),
        ]);

        foreach ($amounts as $i => $amount) {
            CommercialSaleInstallment::query()->create([
                'sale_id' => $sale->id,
                'number' => $i + 1,
                'amount_cents' => $amount,
                'due_date' => now()->addMonths($i),
                'method' => 'cartao',
                'status' => CommercialSaleInstallment::STATUS_PENDENTE,
            ]);
        }

        return $sale;
    }
}
