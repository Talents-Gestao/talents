<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Exceptions\PsychosocialDocumentException;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PsychosocialDocumentVersion;
use App\Models\PsychosocialReviewEvent;
use App\Models\PsychosocialReviewRound;
use App\Models\Survey;
use App\Services\Psychosocial\PsychosocialDocumentService;
use App\Services\Psychosocial\ReviewRoundService;
use App\Support\Nr1Shell\Nr1Shell;
use App\Support\ReviewRoundPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Rodada de revisão e publicação da Talents (campanha V11): gera os dois documentos e publica. A tela é a seção «Parecer»
 * do painel NR-1; a antiga Central de documentos só redireciona para ela. A empresa recebe no painel depois de "Publicado".
 * A revisão externa (PASSEG) foi removida em 04/12/2026.
 */
class ReviewRoundAdminController extends Controller
{
    public function __construct(
        private readonly ReviewRoundService $rounds,
        private readonly PsychosocialDocumentService $documents,
    ) {}

    /** URL antiga da Central de documentos (favoritos, e-mails): leva ao «Parecer» da campanha. */
    public function index(Company $company, Survey $survey): RedirectResponse
    {
        $this->authorizeSurvey($company, $survey);

        return redirect(Nr1Shell::parecerUrl($survey));
    }

    /**
     * Dados da rodada para o «Parecer» do painel NR-1 (Talents).
     *
     * @return array<string, mixed>
     */
    public function panelProps(Company $company, Survey $survey): array
    {
        $this->authorizeSurvey($company, $survey);

        $current = $this->rounds->currentRound($survey);
        $published = $this->rounds->publishedRound($survey);

        return [
            'round' => $current ? $this->present($company, $survey, $current, withActions: true) : null,
            // A empresa continua vendo a última rodada publicada enquanto uma nova revisão está em andamento.
            'publishedRound' => $published !== null && $published->id !== $current?->id
                ? $this->present($company, $survey, $published, withActions: false)
                : null,
            'canStart' => $current === null || $current->isPublished(),
            'statusLabels' => PsychosocialReviewRound::STATUS_LABELS,
        ];
    }

    public function start(Request $request, Company $company, Survey $survey): RedirectResponse
    {
        $this->authorizeSurvey($company, $survey);

        return $this->act($company, $survey, 'Revisão iniciada. Gere os documentos para começar.', fn () => $this->rounds->start($survey, $request->user()));
    }

    public function regenerate(Request $request, Company $company, Survey $survey, PsychosocialReviewRound $round): RedirectResponse
    {
        $this->authorizeRound($company, $survey, $round);

        return $this->act($company, $survey, 'Documentos gerados: nova versão congelada, com hash.', fn () => $this->rounds->regenerate($round, $request->user()));
    }

    /** «Voltar para edição»: rodada parada na antiga revisão externa volta a «Em edição». */
    public function reopen(Request $request, Company $company, Survey $survey, PsychosocialReviewRound $round): RedirectResponse
    {
        $this->authorizeRound($company, $survey, $round);

        return $this->act($company, $survey, 'Rodada de volta para edição.', fn () => $this->rounds->reopen($round, $request->user()));
    }

    public function publish(Request $request, Company $company, Survey $survey, PsychosocialReviewRound $round): RedirectResponse
    {
        $this->authorizeRound($company, $survey, $round);

        return $this->act($company, $survey, 'Documentos publicados para a empresa.', fn () => $this->rounds->publish($round, $request->user()));
    }

    public function download(Request $request, Company $company, Survey $survey, PsychosocialDocumentVersion $version): SymfonyResponse
    {
        $this->authorizeSurvey($company, $survey);
        abort_unless((int) $version->document->survey_id === (int) $survey->id, 404);

        try {
            return $this->documents->download($version, $request->user(), $request->ip());
        } catch (PsychosocialDocumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    private function act(Company $company, Survey $survey, string $success, callable $action): RedirectResponse
    {
        try {
            $action();
        } catch (PsychosocialDocumentException $exception) {
            return $this->back($company, $survey)->with('error', $exception->getMessage());
        }

        return $this->back($company, $survey)->with('success', $success);
    }

    private function back(Company $company, Survey $survey): RedirectResponse
    {
        // Ações disparadas pelo shell NR-1 voltam para ele (só caminhos internos /nr1); sem o campo, o «Parecer».
        $return = request()->input('_nr1_return');
        if (is_string($return) && str_starts_with($return, '/nr1') && ! str_contains($return, '//')) {
            return redirect()->to($return);
        }

        return redirect(Nr1Shell::parecerUrl($survey));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Company $company, Survey $survey, PsychosocialReviewRound $round, bool $withActions): array
    {
        $round->loadMissing(['executiveVersion.document', 'technicalVersion.document']);
        $open = ! $round->isPublished();

        return array_merge(ReviewRoundPresenter::base($round), [
            'versions' => ReviewRoundPresenter::versions(
                $round,
                fn (PsychosocialDocumentVersion $version) => route('admin.companies.surveys.documents.download', [$company->id, $survey->id, $version->id]),
            ),
            'pending' => $withActions && ! $round->isPublished() ? $this->rounds->pending($round) : [],
            'history' => $this->rounds->history($round),
            // Texto da alteração pedida na antiga revisão externa, enquanto a rodada segue parada nesse estado.
            'change_request' => $this->lastChangeRequest($round),
            // Publicar não depende de requires_passeg_review nem de aprovação externa: qualquer rodada não publicada,
            // sem pendências (conferidas no serviço). As paradas na revisão externa encerrada podem voltar para edição.
            'actions' => $withActions ? [
                'regenerate' => $open,
                'reopen' => $round->isLegacyReviewState(),
                'publish' => $open,
            ] : ['regenerate' => false, 'reopen' => false, 'publish' => false],
        ]);
    }

    /**
     * Texto da última alteração solicitada na antiga revisão externa, enquanto a rodada segue nesse estado.
     *
     * @return array{text: ?string, by: string, at: ?string}|null
     */
    private function lastChangeRequest(PsychosocialReviewRound $round): ?array
    {
        if ($round->status !== PsychosocialReviewRound::STATUS_CHANGES_REQUESTED) {
            return null;
        }

        $event = $round->events()->where('action', 'change_requested')->with('user:id,name')->orderByDesc('id')->first();

        return $event instanceof PsychosocialReviewEvent ? [
            'text' => $event->body,
            'by' => $event->user?->name ?? 'Revisor',
            'at' => $event->created_at?->format('d/m/Y H:i'),
        ] : null;
    }

    private function authorizeSurvey(Company $company, Survey $survey): void
    {
        abort_unless((int) $survey->company_id === (int) $company->id, 404);
        abort_unless($survey->usesReviewFlow(), 404);
    }

    private function authorizeRound(Company $company, Survey $survey, PsychosocialReviewRound $round): void
    {
        $this->authorizeSurvey($company, $survey);
        abort_unless((int) $round->survey_id === (int) $survey->id, 404);
    }
}
