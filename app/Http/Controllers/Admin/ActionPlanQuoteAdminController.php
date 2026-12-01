<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Exceptions\Nr1CampaignException;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Nr1Opportunity;
use App\Models\Survey;
use App\Services\Nr1\Nr1OpportunityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * «Orçamentos solicitados» no Plano de ação da Talents: muda a situação (Nova / Em análise / Respondida) de um pedido de
 * orçamento da campanha. A lista vem nas props do plano, montada só para a Talents.
 */
class ActionPlanQuoteAdminController extends Controller
{
    public function __construct(private readonly Nr1OpportunityService $opportunities) {}

    public function updateStatus(Request $request, Company $company, Survey $survey, Nr1Opportunity $opportunity): RedirectResponse
    {
        abort_unless((int) $survey->company_id === (int) $company->id, 404);
        abort_unless(
            (int) $opportunity->survey_id === (int) $survey->id
                && (int) $opportunity->company_id === (int) $company->id
                && $opportunity->origin === Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE,
            404,
        );

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Nr1Opportunity::QUOTE_STATUS_LABELS))],
        ], [
            'status.required' => 'Escolha a situação.',
            'status.in' => 'Situação inválida.',
        ]);

        try {
            $this->opportunities->changeQuoteStatus($opportunity, $request->user(), $data['status']);
        } catch (Nr1CampaignException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Situação do orçamento atualizada.');
    }
}
