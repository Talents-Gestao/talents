<?php

declare(strict_types=1);

namespace App\Http\Controllers\Perception;

use App\Http\Controllers\Controller;
use App\Models\PerceptionOwnerLink;
use App\Support\Perception\PerceptionJourney;
use App\Support\Perception\PerceptionOwnerLinks;
use App\Support\Perception\PerceptionOwnerResponses;
use App\Support\Perception\PerceptionQuestionnaire;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Jornada do empresário pelo link da empresa, sem login (PRD 7.14): vídeo → 7 perguntas → pesquisa NR-1 da campanha
 * ativa. Uma conclusão das 7 perguntas por empresa e mês, no servidor; a segunda tentativa segue direto para a pesquisa.
 * A página só expõe o nome da empresa; as respostas ficam no nível da empresa (sem usuário).
 */
class PublicOwnerController extends Controller
{
    public function __construct(
        private readonly PerceptionOwnerLinks $links,
        private readonly PerceptionOwnerResponses $responses,
        private readonly PerceptionJourney $journey,
    ) {}

    public function show(string $token): Response
    {
        $link = $this->links->findActiveOrFail($token);

        if (! PerceptionQuestionnaire::isReady(PerceptionQuestionnaire::OWNER)) {
            return Inertia::render('Perception/Preparing', ['company' => $this->companyPayload($link)]);
        }

        $answered = $this->responses->answeredThisMonth($link->company);

        return Inertia::render('Perception/Owner', [
            'token' => $token,
            'company' => $this->companyPayload($link),
            'answered' => $answered,
            'already' => (bool) session()->pull('perception_owner_already', false),
            'survey_url' => $this->journey->ownerUrl($this->journey->activeSurvey($link->company)),
            'flow' => $answered ? null : PerceptionQuestionnaire::payload(PerceptionQuestionnaire::OWNER) + [
                'submit_url' => route('perception.owner.store', ['token' => $token]),
            ],
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $link = $this->links->findActiveOrFail($token);

        abort_unless(PerceptionQuestionnaire::isReady(PerceptionQuestionnaire::OWNER), 404);

        $data = $request->validate(
            PerceptionQuestionnaire::rules(PerceptionQuestionnaire::OWNER) + ['video_completed' => ['sometimes', 'boolean']],
            PerceptionQuestionnaire::messages(),
        );

        $result = $this->responses->record(
            $link->company,
            PerceptionQuestionnaire::normalize(PerceptionQuestionnaire::OWNER, $data['answers']),
            (bool) ($data['video_completed'] ?? false),
        );

        if ($result === PerceptionOwnerResponses::ALREADY) {
            session()->put('perception_owner_already', true);
        }

        return redirect()->route('perception.owner.show', ['token' => $token]);
    }

    /** @return array{name: string} */
    private function companyPayload(PerceptionOwnerLink $link): array
    {
        return ['name' => (string) $link->company->name];
    }
}
