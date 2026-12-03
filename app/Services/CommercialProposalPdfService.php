<?php

namespace App\Services;

use App\Models\CommercialProposal;
use App\Models\CommercialSetting;
use App\Services\Commercial\CommercialProposalServiceLines;
use App\Support\Commercial\ProposalPriceDisplay;
use App\Support\CommercialProposalPdfOptionalSections;
use App\Support\TalentsLogoDataUri;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;

class CommercialProposalPdfService
{
    public function generate(CommercialProposal $proposal): \Barryvdh\DomPDF\PDF
    {
        $proposal->loadMissing('seller:id,name,email');
        $settings = CommercialSetting::current();

        $this->ensureDompdfWritableDirs();

        $fontDir = storage_path('fonts');
        $tempDir = storage_path('app/dompdf-tmp');
        $chroot = realpath(base_path()) ?: base_path();

        $price = ProposalPriceDisplay::forProposal($proposal);

        $pdf = Pdf::loadView('reports.commercial-proposal', [
            'proposal' => $proposal,
            'settings' => $settings,
            'logoBase64' => TalentsLogoDataUri::get(),
            'services' => $this->serviceLines($proposal, $settings, $price),
            'priceDisplay' => $price,
            'optionalSections' => CommercialProposalPdfOptionalSections::forProposal($proposal, $settings),
            'validityDate' => now()->copy()->addDays((int) $settings->pdf_validade_dias),
        ]);

        $pdf->setOption('fontDir', $fontDir);
        $pdf->setOption('fontCache', $fontDir);
        $pdf->setOption('tempDir', $tempDir);
        $pdf->setOption('chroot', $chroot);
        $pdf->setPaper('a4');

        $this->stampPageNumbers($pdf);

        return $pdf;
    }

    /**
     * «Página X de Y» no rodapé, à direita, sob o número da proposta.
     * O total de páginas só existe depois do render; por CSS (counter(pages)) o DomPDF devolve 0.
     */
    private function stampPageNumbers(\Barryvdh\DomPDF\PDF $pdf): void
    {
        $pdf->render();

        $mm = 72 / 25.4;
        $right = (210 - 17) * $mm;   // A4 menos a margem lateral do template
        $top = 281.9 * $mm;          // 2ª linha do rodapé fixo (ver @page e .footer no template)
        $size = 7.5;
        $color = [0.42, 0.447, 0.502]; // #6b7280

        $pdf->getDomPDF()->getCanvas()->page_script(
            function (int $pageNumber, int $pageCount, $canvas, $fontMetrics) use ($right, $top, $size, $color): void {
                $font = $fontMetrics->getFont('DejaVu Sans');
                $text = "Página {$pageNumber} de {$pageCount}";
                $width = $fontMetrics->getTextWidth($text, $font, $size);
                $canvas->text($right - $width, $top, $text, $font, $size, $color);
            }
        );
    }

    /**
     * Recorrente sem valor mensal gravado não passa em isRecurringService(): o PDF mostra
     * a linha do acompanhamento com o total do período (o mensal exibido é total ÷ meses, sem gravar).
     *
     * @return array<int, array<string, mixed>>
     */
    private function serviceLines(CommercialProposal $proposal, CommercialSetting $settings, ProposalPriceDisplay $price): array
    {
        $lines = CommercialProposalServiceLines::forProposal($proposal, $settings);

        if ($price->monthlyDerived && $lines === []) {
            return [[
                'key' => 'recorrente',
                'label' => CommercialProposalServiceLines::labelForKey('recorrente'),
                'detail' => '',
                'observation' => trim((string) ($proposal->recurring_notes ?? '')),
                'description' => '',
                'value_cents' => $price->totalCents,
                'subtotal_cents' => $price->totalCents,
                'discount_cents' => 0,
            ]];
        }

        return $lines;
    }

    /**
     * DomPDF grava métricas de fonte e imagens temporárias; sem pastas graváveis o render falha (500).
     */
    private function ensureDompdfWritableDirs(): void
    {
        foreach ([storage_path('fonts'), storage_path('app/dompdf-tmp')] as $dir) {
            File::ensureDirectoryExists($dir);
        }
    }
}
