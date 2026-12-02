<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Exceptions\Nr1CampaignException;
use App\Http\Controllers\Controller;
use App\Models\Survey;
use App\Services\Nr1\Nr1OpportunityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * «Solicitar orçamento Talents» no Plano de ação (V11 e modelo anterior). Só um POST explícito cria o pedido; ver a tela não cria nada.
 */
class ActionPlanQuoteController extends Controller
{
    public function __construct(private readonly Nr1OpportunityService $opportunities) {}

    public function store(Request $request, Survey $survey): RedirectResponse
    {
        abort_unless((int) $survey->company_id === (int) $request->user()->company_id, 404);

        try {
            $this->opportunities->requestActionPlanQuote($survey, $request->user());
        } catch (Nr1CampaignException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Orçamento solicitado. A Talents entrará em contato.');
    }
}
