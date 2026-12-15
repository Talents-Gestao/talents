<?php

declare(strict_types=1);

namespace App\Support\Perception;

use App\Models\Company;
use App\Models\Survey;
use App\Models\SurveyAudienceLink;
use Illuminate\Support\Collection;

/**
 * Pesquisa NR-1 do link dos colaboradores (PRD 7.14): vídeo do colaborador → pesquisa de 39 perguntas da campanha ativa.
 * Reaproveita a rota pública da campanha (`survey.public`); não há fluxo paralelo. Este serviço só decide QUAL
 * campanha, QUAL endereço e em que situação o link está; não guarda nada sobre quem abre o link.
 */
final class PerceptionJourney
{
    public const STATE_OPEN = 'open';

    public const STATE_NOT_OPEN = 'not_open';

    public const STATE_CLOSED = 'closed';

    public const STATE_INVITATIONS_ONLY = 'invitations_only';

    public const STATE_MODULE_OFF = 'module_off';

    /**
     * Situação do link dos colaboradores: `open` (campanha ativa, no período e sem convite de uso único: a mais recente),
     * `invitations_only` (só há campanha aberta por convite), `closed` (a última campanha foi encerrada ou passou do
     * período), `not_open` (rascunho, em edição, ainda não começou ou nenhuma) e `module_off` (NR-1 desligado na empresa).
     *
     * @return array{state: string, url: string|null, title: string|null, active_count: int}
     */
    public function employeeState(Company $company): array
    {
        $result = fn (string $state, ?Survey $survey = null, ?string $url = null, int $count = 0) => [
            'state' => $state,
            'url' => $url,
            'title' => $survey?->title,
            'active_count' => $count,
        ];

        if (! $company->hasNr1Enabled()) {
            return $result(self::STATE_MODULE_OFF);
        }

        $open = $this->openSurveys($company);
        $survey = $open->first();
        if ($survey !== null) {
            $url = $this->employeeUrl($survey);

            // Campanha com links por público sem o «Time» aberto: para o colaborador, a pesquisa não abriu.
            return $url !== null
                ? $result(self::STATE_OPEN, $survey, $url, $open->count())
                : $result(self::STATE_NOT_OPEN, $survey);
        }

        $byInvitation = Survey::query()
            ->where('company_id', $company->id)
            ->where('status', 'active')
            ->where('uses_invitations', true)
            ->orderByDesc('id')
            ->get()
            ->first(fn (Survey $candidate) => $candidate->publicParticipationClosureReason() === null);
        if ($byInvitation !== null) {
            return $result(self::STATE_INVITATIONS_ONLY, $byInvitation);
        }

        $latest = Survey::query()->where('company_id', $company->id)->orderByDesc('id')->first();
        if ($latest !== null && ($latest->status === 'closed' || $latest->publicParticipationClosureReason() === 'ended')) {
            return $result(self::STATE_CLOSED, $latest);
        }

        return $result(self::STATE_NOT_OPEN, $latest);
    }

    /**
     * Campanha da jornada: a mais recente com status ativo, dentro da janela e sem convite de uso único (a pessoa que
     * entra pelo link da empresa não tem convite). Nulo quando não há nenhuma.
     */
    public function activeSurvey(Company $company): ?Survey
    {
        return $this->openSurveys($company)->first();
    }

    /** Quantas campanhas atendem à regra acima (mais de uma: vale a mais recente; o admin vê o aviso). */
    public function activeCount(Company $company): int
    {
        return $this->openSurveys($company)->count();
    }

    /** Endereço da pesquisa para o colaborador: o link «Time», quando a campanha tem links por público, ou o link geral. */
    public function employeeUrl(?Survey $survey): ?string
    {
        if ($survey === null) {
            return null;
        }

        if ($survey->audienceLinks()->exists()) {
            $link = $survey->audienceLinks()->where('audience', SurveyAudienceLink::AUDIENCE_TEAM)->first();

            return $link !== null && $link->closureReason() === null ? route('survey.public', ['token' => $link->token]) : null;
        }

        return route('survey.public', ['token' => $survey->public_token]);
    }

    /** @return Collection<int, Survey> */
    private function openSurveys(Company $company): Collection
    {
        return Survey::query()
            ->where('company_id', $company->id)
            ->where('status', 'active')
            ->where('uses_invitations', false)
            ->orderByDesc('id')
            ->get()
            ->filter(fn (Survey $survey) => $survey->publicParticipationClosureReason() === null)
            ->values();
    }
}
