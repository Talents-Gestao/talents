<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Exceptions\PsychosocialDocumentException;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\DocumentShare;
use App\Models\PsychosocialDocumentVersion;
use App\Models\PsychosocialPassegOptionChange;
use App\Models\PsychosocialReviewEvent;
use App\Models\PsychosocialReviewRound;
use App\Models\Survey;
use App\Models\User;
use App\Services\Mfa\MfaService;
use App\Services\Psychosocial\PsychosocialDocumentService;
use App\Services\Psychosocial\ReviewRoundService;
use App\Support\Nr1Shell\Nr1Shell;
use App\Support\ReviewRoundPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Rodada de revisão e publicação da Talents (campanha V11): gera os dois documentos, publica (e, quando exigida, envia
 * à PASSEG). A tela é a seção «Parecer» do painel NR-1; a antiga Central de documentos só redireciona para ela.
 * O revisor externo age em /revisao; a empresa recebe no painel depois de "Publicado".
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
            'requiresPassegReview' => (bool) $survey->requires_passeg_review,
            'requirementChanges' => PsychosocialPassegOptionChange::query()->where('survey_id', $survey->id)->with('user:id,name')->orderByDesc('id')->get()
                ->map(fn (PsychosocialPassegOptionChange $change) => [
                    'id' => $change->id,
                    'by' => $change->user?->name ?? 'Sistema',
                    'at' => $change->changed_at->format('d/m/Y H:i'),
                    'previous' => $change->previous_value,
                    'new' => $change->new_value,
                ])->all(),
            'canChangeReviewRequirement' => $current === null || in_array($current->status, [PsychosocialReviewRound::STATUS_DRAFT, PsychosocialReviewRound::STATUS_PUBLISHED], true),
            'round' => $current ? $this->present($company, $survey, $current, withActions: true) : null,
            // A empresa continua vendo a última rodada publicada enquanto uma nova revisão está em andamento.
            'publishedRound' => $published !== null && $published->id !== $current?->id
                ? $this->present($company, $survey, $published, withActions: false)
                : null,
            'canStart' => $current === null || $current->isPublished(),
            'reviewers' => $this->reviewers(),
            'approvalMeaning' => ReviewRoundService::APPROVAL_MEANING,
            'statusLabels' => PsychosocialReviewRound::STATUS_LABELS,
        ];
    }

    public function start(Request $request, Company $company, Survey $survey): RedirectResponse
    {
        $this->authorizeSurvey($company, $survey);

        return $this->act($company, $survey, 'Revisão iniciada. Gere os documentos para começar.', fn () => $this->rounds->start($survey, $request->user()));
    }

    public function updateReviewRequirement(Request $request, Company $company, Survey $survey): RedirectResponse
    {
        $this->authorizeSurvey($company, $survey);

        $data = $request->validate(['requires_passeg_review' => ['required', 'boolean']]);
        $required = (bool) $data['requires_passeg_review'];

        return $this->act(
            $company,
            $survey,
            $required ? 'Revisão PASSEG exigida nesta campanha.' : 'Revisão PASSEG não exigida: a Talents publica diretamente.',
            fn () => $this->rounds->setPassegReviewRequired($survey, $request->user(), $required),
        );
    }

    public function regenerate(Request $request, Company $company, Survey $survey, PsychosocialReviewRound $round): RedirectResponse
    {
        $this->authorizeRound($company, $survey, $round);

        return $this->act($company, $survey, 'Documentos gerados: nova versão congelada, com hash.', fn () => $this->rounds->regenerate($round, $request->user()));
    }

    public function send(Request $request, Company $company, Survey $survey, PsychosocialReviewRound $round): RedirectResponse
    {
        $this->authorizeRound($company, $survey, $round);

        $data = $request->validate([
            'reviewer_id' => ['required', 'integer', 'exists:users,id'],
            'share_days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);

        return $this->act($company, $survey, 'Enviado à revisão da PASSEG.', fn () => $this->rounds->send(
            $round,
            $request->user(),
            User::query()->findOrFail($data['reviewer_id']),
            (int) ($data['share_days'] ?? 30),
        ));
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
        $editable = in_array($round->status, [PsychosocialReviewRound::STATUS_DRAFT, PsychosocialReviewRound::STATUS_CHANGES_REQUESTED], true);

        return array_merge(ReviewRoundPresenter::base($round), [
            'versions' => ReviewRoundPresenter::versions(
                $round,
                fn (PsychosocialDocumentVersion $version) => route('admin.companies.surveys.documents.download', [$company->id, $survey->id, $version->id]),
            ),
            'pending' => $withActions && ! $round->isPublished() ? $this->rounds->pending($round) : [],
            'history' => $this->rounds->history($round),
            'shares' => $this->shares($round),
            'change_request' => $this->lastChangeRequest($round),
            // Depois de uma alteração solicitada, o reenvio exige gerar novas versões (regra do ReviewRoundService::send).
            'needs_regeneration' => $round->status === PsychosocialReviewRound::STATUS_CHANGES_REQUESTED
                && (int) $round->events()->where('action', 'regenerated')->max('id') < (int) $round->events()->where('action', 'change_requested')->max('id'),
            'actions' => $withActions ? [
                'regenerate' => $editable,
                'send' => $editable && $survey->requires_passeg_review,
                'publish' => $round->status === PsychosocialReviewRound::STATUS_APPROVED
                    || ($round->status === PsychosocialReviewRound::STATUS_DRAFT && ! $survey->requires_passeg_review),
            ] : ['regenerate' => false, 'send' => false, 'publish' => false],
        ]);
    }

    /**
     * Revisores que podem receber a rodada: conta ativa, senha definida pelo convite e organização aprovadora ativa. O
     * estado do MFA só informa (o revisor cadastra o autenticador no primeiro acesso a /revisao).
     *
     * @return list<array{id: int, name: string, organization: ?string, mfa_active: bool}>
     */
    private function reviewers(): array
    {
        $mfa = app(MfaService::class);

        return User::query()
            ->where('is_active', true)
            ->whereNotNull('password_set_at')
            ->whereHas('workspaces', fn ($q) => $q->where('role', UserRole::ExternalReviewer)->where('is_active', true)
                ->whereHas('approverOrganization', fn ($o) => $o->where('is_active', true)))
            ->with(['workspaces' => fn ($q) => $q->where('role', UserRole::ExternalReviewer)->where('is_active', true)->with('approverOrganization:id,name')])
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'organization' => $user->workspaces->first()?->approverOrganization?->name,
                'mfa_active' => $mfa->isActive($user),
            ])
            ->all();
    }

    /**
     * A quem a rodada foi enviada (um item por revisor), quando e até quando o acesso vale.
     *
     * @return list<array{reviewer: ?string, organization: ?string, shared_at: ?string, expires_at: ?string, active: bool}>
     */
    private function shares(PsychosocialReviewRound $round): array
    {
        $versionIds = array_values(array_filter([$round->executive_version_id, $round->technical_version_id]));
        if ($versionIds === []) {
            return [];
        }

        return DocumentShare::query()
            ->whereIn('document_version_id', $versionIds)
            ->with(['reviewer:id,name', 'organization:id,name'])
            ->orderByDesc('shared_at')
            ->get()
            ->unique('reviewer_id')
            ->map(fn (DocumentShare $share) => [
                'reviewer' => $share->reviewer?->name,
                'organization' => $share->organization?->name,
                'shared_at' => $share->shared_at?->format('d/m/Y H:i'),
                'expires_at' => $share->expires_at?->format('d/m/Y H:i'),
                'active' => $share->isActive(),
            ])
            ->values()
            ->all();
    }

    /**
     * Texto da última alteração solicitada pelo revisor, enquanto a rodada está devolvida à Talents.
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
