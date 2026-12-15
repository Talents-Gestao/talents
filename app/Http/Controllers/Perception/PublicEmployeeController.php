<?php

declare(strict_types=1);

namespace App\Http\Controllers\Perception;

use App\Http\Controllers\Controller;
use App\Models\PerceptionEmployeeLink;
use App\Models\PerceptionEmployeeResponse;
use App\Support\Nr1GroupPrivacy;
use App\Support\Perception\PerceptionEmployeeLinks;
use App\Support\Perception\PerceptionJourney;
use App\Support\Perception\PerceptionQuestionnaire;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Página pública dos colaboradores pelo link da empresa (PRD 7.14). Anônima: não pede nem guarda nome, e-mail, IP,
 * user agent ou qualquer identificador; a resposta leva só a empresa e o mês.
 */
class PublicEmployeeController extends Controller
{
    public function __construct(
        private readonly PerceptionEmployeeLinks $links,
        private readonly PerceptionJourney $journey,
    ) {}

    public function show(string $token): Response|HttpResponse
    {
        $link = $this->links->findActiveOrFail($token);
        // Próxima etapa: o navegador segue para a pesquisa NR-1. O servidor não guarda ligação entre as 7 respostas e as
        // da pesquisa (PRD 7.14); nulo quando não há campanha aberta.
        $surveyUrl = $this->journey->employeeUrl($this->journey->activeSurvey($link->company));

        // 7 perguntas ainda com texto provisório: o colaborador não as vê e vai direto para a pesquisa NR-1 (com o vídeo
        // antes, só se ele for final). Sem campanha aberta, só o aviso de que a pesquisa ainda não abriu.
        if (! PerceptionQuestionnaire::isReady(PerceptionQuestionnaire::EMPLOYEE)) {
            if ($surveyUrl === null) {
                return Inertia::render('Perception/SurveyNotOpen', ['company' => $this->companyPayload($link)]);
            }
            if (! PerceptionQuestionnaire::hasFinalVideo(PerceptionQuestionnaire::EMPLOYEE)) {
                return Inertia::location($surveyUrl);
            }

            return Inertia::render('Perception/Employee', [
                'token' => $token,
                'company' => $this->companyPayload($link),
                'survey_url' => $surveyUrl,
                'video_only' => true,
                'flow' => PerceptionQuestionnaire::videoOnlyPayload(PerceptionQuestionnaire::EMPLOYEE),
            ]);
        }

        return Inertia::render('Perception/Employee', [
            'token' => $token,
            'company' => $this->companyPayload($link),
            'survey_url' => $surveyUrl,
            'flow' => PerceptionQuestionnaire::payload(PerceptionQuestionnaire::EMPLOYEE) + [
                'submit_url' => route('perception.employee.store', ['token' => $token]),
            ],
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $link = $this->links->findActiveOrFail($token);

        // Erro de formulário (e não redirecionamento simples): uma página já aberta não pode tomar a recusa por sucesso.
        if (! PerceptionQuestionnaire::isReady(PerceptionQuestionnaire::EMPLOYEE)) {
            throw ValidationException::withMessages([
                'answers' => 'O questionário está em preparação. Tente novamente mais tarde.',
            ]);
        }

        $data = $request->validate(
            PerceptionQuestionnaire::rules(PerceptionQuestionnaire::EMPLOYEE),
            PerceptionQuestionnaire::messages(),
        );

        PerceptionEmployeeResponse::query()->create([
            'company_id' => $link->company_id,
            'answers' => PerceptionQuestionnaire::normalize(PerceptionQuestionnaire::EMPLOYEE, $data['answers']),
            'completed_month' => Nr1GroupPrivacy::month(now()),
        ]);

        // O modal de sucesso aparece na própria página (sem página de agradecimento separada).
        return redirect()->route('perception.employee.show', ['token' => $token]);
    }

    /** Endereço antigo da página de agradecimento: volta ao link (que mostra «Você já respondeu» neste navegador). */
    public function thanks(string $token): RedirectResponse
    {
        $this->links->findActiveOrFail($token);

        return redirect()->route('perception.employee.show', ['token' => $token]);
    }

    /**
     * Só o nome da empresa: a marca por cliente está desativada (logo e cores da empresa não são lidos).
     *
     * @return array{name: string}
     */
    private function companyPayload(PerceptionEmployeeLink $link): array
    {
        return ['name' => (string) $link->company->name];
    }
}
