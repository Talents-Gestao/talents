<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Exceptions\Nr1CampaignException;
use App\Http\Controllers\Controller;
use App\Models\Survey;
use App\Models\SurveyServiceSuggestion;
use App\Services\Nr1\Nr1SolutionService;
use App\Services\SurveyServiceSuggestionService;
use App\Support\Nr1ServiceCards;
use App\Support\Nr1Shell\Nr1Shell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Soluções Talents para a empresa: recomendações por dimensão em atenção e serviços do catálogo liberados, só depois de
 * «Publicado» (as rotas passam por survey.published). A tela é o bloco «Serviços que a empresa pode contratar» do Plano de ação no painel
 * NR-1; a URL antiga só redireciona. Ver a tela não cria nada; «Solicitar conversa» é um POST explícito.
 */
class SolutionsController extends Controller
{
    public function __construct(private readonly Nr1SolutionService $solutions) {}

    /** URL antiga das Soluções da empresa: leva ao bloco «Serviços que a empresa pode contratar» do Plano de ação. */
    public function show(Request $request, Survey $survey): RedirectResponse
    {
        $this->authorizeSurvey($request, $survey);

        return redirect()->to(route('nr1.plano-de-acao', ['campanha' => $survey->id]).'#'.Nr1Shell::SERVICES_ANCHOR);
    }

    /**
     * Dados do bloco «Soluções Talents» do Plano de ação (empresa).
     *
     * @return array<string, mixed>
     */
    public function panelProps(Request $request, Survey $survey): array
    {
        $this->authorizeSurvey($request, $survey);

        return [
            'cards' => Nr1ServiceCards::all(),
            'recommendations' => $this->solutions->recommendations($survey, forCompany: true),
            'requests' => $this->solutions->companyRequests($survey),
            'canRequest' => $request->user()->canAccess(PermissionModule::Pesquisas, PermissionAction::Edit),
            'serviceSuggestions' => app(SurveyServiceSuggestionService::class)->payload($survey, forTalents: false),
        ];
    }

    public function requestSuggestedService(Request $request, Survey $survey, SurveyServiceSuggestion $suggestion): RedirectResponse
    {
        abort_unless((int) $survey->company_id === (int) $request->user()->contextCompanyId(), 404);

        try {
            app(SurveyServiceSuggestionService::class)->requestConversation($survey, $suggestion, $request->user());
        } catch (Nr1CampaignException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Conversa solicitada. A Talents entrará em contato.');
    }

    public function requestConversation(Request $request, Survey $survey, int $match): RedirectResponse
    {
        abort_unless((int) $survey->company_id === (int) $request->user()->company_id, 404);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        try {
            $this->solutions->requestConversation($survey, $request->user(), $match, $data['note'] ?? null);
        } catch (Nr1CampaignException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Conversa solicitada. A Talents entrará em contato.');
    }

    private function authorizeSurvey(Request $request, Survey $survey): void
    {
        abort_unless((int) $survey->company_id === (int) $request->user()->company_id, 404);
        abort_unless($survey->usesReviewFlow(), 404);
    }
}
