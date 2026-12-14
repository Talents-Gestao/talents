<?php

declare(strict_types=1);

namespace App\Support\Perception;

use App\Models\Company;
use App\Models\Survey;
use App\Models\SurveyAudienceLink;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Pesquisa NR-1 que fecha a jornada por link da empresa (PRD 7.14): vídeo → 7 perguntas → pesquisa de 39 perguntas.
 * Reaproveita a rota pública da campanha (`survey.public`); não há fluxo paralelo. Este serviço só decide QUAL
 * campanha e QUAL endereço, e nunca liga as respostas das 7 perguntas às da pesquisa.
 */
final class PerceptionJourney
{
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

    /**
     * Endereço da pesquisa para o empresário: o link do público «Gestão» da campanha, criado na primeira vez. É ele que
     * marca a resposta como do empresário (sem setor), em qualquer campanha, com ou sem links por público.
     */
    public function ownerUrl(?Survey $survey): ?string
    {
        if ($survey === null) {
            return null;
        }

        $link = SurveyAudienceLink::query()->firstOrCreate(
            ['survey_id' => $survey->id, 'audience' => SurveyAudienceLink::AUDIENCE_MANAGEMENT],
            ['token' => Str::random(40), 'enabled' => true],
        );

        return $link->closureReason() === null ? route('survey.public', ['token' => $link->token]) : null;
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
