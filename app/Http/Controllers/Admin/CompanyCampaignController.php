<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Surveys\CreateSurveyCampaign;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Support\Companies\CompanyDepartments;
use App\Support\Nr1Shell\Nr1CampaignStart;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Criação de campanha NR-1 pelo admin, para uma empresa; a regra de criação é a mesma do portal. */
class CompanyCampaignController extends Controller
{
    public function create(Company $company): Response|RedirectResponse
    {
        $this->ensureEligible($company);
        $templates = CreateSurveyCampaign::templates($company->id);

        if ($templates->isEmpty()) {
            return redirect()->route('nr1.empresas')->with('error', "{$company->name} não tem modelo de pesquisa vinculado. Vincule um na ficha da empresa, em «Mapeamentos disponíveis».");
        }

        return Inertia::render('Admin/Companies/Campaigns/Create', [
            'company' => $company->only(['id', 'name']),
            'templates' => $templates,
            'defaultTemplateId' => CreateSurveyCampaign::defaultTemplateId($templates),
            'hasDepartments' => CompanyDepartments::hasActive($company->id),
            'departmentsUrl' => route('admin.companies.edit', ['company' => $company, 'setores' => 1]),
        ]);
    }

    public function store(Request $request, Company $company, CreateSurveyCampaign $createCampaign): RedirectResponse
    {
        $this->ensureEligible($company);
        $data = $request->validate(CreateSurveyCampaign::rules());
        // Só o que o formulário oferece: modelo vinculado à empresa e ativo.
        abort_unless(CreateSurveyCampaign::templates($company->id)->contains('id', (int) $data['survey_template_id']), 404);

        $survey = $createCampaign->execute($company->id, $data);

        return redirect()
            ->route('nr1.visao-geral', ['empresa' => $company->id, 'campanha' => $survey->id])
            ->with('success', 'Campanha criada.');
    }

    private function ensureEligible(Company $company): void
    {
        abort_unless(Nr1CampaignStart::companyEligible($company), 403, 'Empresa inativa ou sem o módulo NR-1.');
    }
}
