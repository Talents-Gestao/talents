<?php

declare(strict_types=1);

namespace App\Services\Nr1;

use App\Models\Survey;
use App\Models\SurveyInstrumentVersion;
use App\Models\SurveyTemplate;
use App\Services\ReportGenerator;
use App\Support\Nr1InstrumentMatrix;
use App\Support\Nr1ResponseScale;
use App\Support\TalentsLogoDataUri;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * «Baixar questionário»: o instrumento NR-1 V11 (39 itens) em PDF, só com o texto das afirmações (nenhuma resposta,
 * resultado ou pessoa). As afirmações vêm da versão congelada do instrumento (item_matrix): a da campanha, quando ela
 * tem uma; senão, a mais recente do template importado por nr1:import-instrument-v11. Nada é fixo no código.
 */
class Nr1QuestionnairePdf
{
    public const TITLE = 'Questionário NR-1 — Avaliação de Riscos Psicossociais (39 itens)';

    public function __construct(private readonly ReportGenerator $reports) {}

    /** Versão V11 da campanha (a congelada nela). Nulo quando a campanha não é do modelo V11. */
    public function versionForSurvey(Survey $survey): ?SurveyInstrumentVersion
    {
        if (! $survey->usesReviewFlow()) {
            return null;
        }

        // Consulta à parte (não carrega a relação no $survey): o survey costuma ir para as props da tela e a matriz do
        // instrumento não deve ir junto.
        $frozen = $survey->instrument_version_id !== null ? SurveyInstrumentVersion::query()->find($survey->instrument_version_id) : null;
        if ($frozen !== null && $frozen->instrument_code === Nr1InstrumentMatrix::CODE_TALENTS39) {
            return $frozen;
        }

        $template = $survey->survey_template_id !== null ? SurveyTemplate::query()->find($survey->survey_template_id) : null;

        return $template !== null ? $this->versionForTemplate($template) : null;
    }

    /** Versão mais recente do instrumento V11 de um template. Nula para os demais templates. */
    public function versionForTemplate(SurveyTemplate $template): ?SurveyInstrumentVersion
    {
        return SurveyInstrumentVersion::query()
            ->where('survey_template_id', $template->id)
            ->where('instrument_code', Nr1InstrumentMatrix::CODE_TALENTS39)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Afirmações numeradas na ordem do instrumento, agrupadas por dimensão (na ordem em que aparecem).
     *
     * @return list<array{title: string, items: list<array{number: int, body: string, scale: string}>}>
     */
    public function dimensions(SurveyInstrumentVersion $version): array
    {
        $items = collect((array) $version->item_matrix)
            ->filter(fn ($item) => is_array($item) && filled($item['body'] ?? null))
            ->sortBy(fn (array $item) => (int) ($item['item_number'] ?? 0))
            ->values();

        $dimensions = [];
        foreach ($items as $item) {
            $title = (string) ($item['section_title'] ?? '');
            $last = array_key_last($dimensions);
            if ($last === null || $dimensions[$last]['title'] !== $title) {
                $dimensions[] = ['title' => $title, 'items' => []];
                $last = array_key_last($dimensions);
            }

            $dimensions[$last]['items'][] = [
                'number' => (int) $item['item_number'],
                'body' => (string) $item['body'],
                'scale' => (string) ($item['response_scale'] ?? 'frequency'),
            ];
        }

        return $dimensions;
    }

    /**
     * Dados da view `psychosocial.questionnaire`: só o instrumento (título, versão, escalas e afirmações).
     *
     * @return array<string, mixed>
     */
    public function viewData(SurveyInstrumentVersion $version): array
    {
        $dimensions = $this->dimensions($version);
        $scales = collect($dimensions)->flatMap(fn (array $dimension) => array_column($dimension['items'], 'scale'))->unique()->values();

        return [
            'title' => self::TITLE,
            'versionLabel' => $version->version_label,
            'dimensions' => $dimensions,
            'total' => collect($dimensions)->sum(fn (array $dimension) => count($dimension['items'])),
            'scales' => $scales->mapWithKeys(fn (string $scale) => [$scale => Nr1ResponseScale::labels($scale)])->all(),
            'logoBase64' => TalentsLogoDataUri::get(),
        ];
    }

    public function download(SurveyInstrumentVersion $version): Response
    {
        $data = $this->viewData($version);
        abort_if($data['dimensions'] === [], Response::HTTP_NOT_FOUND);

        $pdf = Pdf::loadView('psychosocial.questionnaire', $data)->setPaper('a4');

        // Rodapé do próprio documento: só a paginação, centralizada (sem URL, data ou título do navegador).
        $dompdf = $this->reports->applyDompdfOptions($pdf)->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont('DejaVu Sans');
        $text = 'Página {PAGE_NUM} de {PAGE_COUNT}';
        $width = $metrics->getTextWidth('Página 00 de 00', $font, 8);
        $canvas->page_text(($canvas->get_width() - $width) / 2, $canvas->get_height() - 30, $text, $font, 8, [0.33, 0.33, 0.33]);
        $bytes = $dompdf->output();
        $filename = 'questionario-nr1-39-itens-'.preg_replace('/[^a-z0-9-]+/i', '-', (string) $version->version_label).'.pdf';

        return response($bytes, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
