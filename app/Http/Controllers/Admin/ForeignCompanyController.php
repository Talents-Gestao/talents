<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Survey;
use App\Support\SurveyPublicationGate;
use App\Tenancy\CrossTenantReader;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ficha somente leitura de um cliente de outro inquilino (a Talents vendo um cliente da PASSEG). Só identificação do
 * cadastro e as campanhas NR-1 que o inquilino dono já publicou; nada de contatos, acessos, credenciais ou dados de
 * colaboradores. Toda ação sobre o cadastro continua exclusiva do inquilino dono.
 */
class ForeignCompanyController extends Controller
{
    public function show(Request $request, int $foreignCompany, CrossTenantReader $reader): Response
    {
        abort_unless($reader->allowedFor($request->user()), 403);
        $company = $reader->foreignCompany($foreignCompany);
        abort_if($company === null, 404);

        $origin = (string) $company->getAttribute('tenant_key');
        $data = $reader->readAs($company, fn (Company $own) => [
            'company' => [
                'id' => (int) $own->id,
                'name' => (string) $own->name,
                'legal_name' => $own->legal_name,
                'cnpj' => $own->cnpj,
                'segment' => $own->segment,
                'city' => $own->address_city,
                'state' => $own->address_state,
                'is_active' => (bool) $own->is_active,
                'nr1_enabled' => $own->hasNr1Enabled(),
                'created_at' => $own->created_at?->toIso8601String(),
            ],
            // Só campanhas já publicadas pelo inquilino dono (mesmo gate do portal da empresa).
            'campaigns' => SurveyPublicationGate::scopeVisible(Survey::query()->where('company_id', $own->id))
                ->orderByDesc('starts_at')
                ->orderByDesc('id')
                ->get(['id', 'title', 'starts_at', 'ends_at', 'published_at', 'created_at'])
                ->map(fn (Survey $survey) => [
                    'id' => (int) $survey->id,
                    'title' => (string) $survey->title,
                    'starts_at' => $survey->starts_at?->toDateString(),
                    'ends_at' => $survey->ends_at?->toDateString(),
                ])
                ->values()
                ->all(),
        ]);

        $data['campaigns'] = array_map(fn (array $campaign) => $campaign + [
            'url' => route('nr1.foreign.show', ['empresa' => $company->id, 'campanha' => $campaign['id']]),
        ], $data['campaigns']);

        return Inertia::render('Admin/Companies/ForeignShow', $data + [
            'origin' => ['key' => $origin, 'label' => $reader->label($origin)],
            'managedByLabel' => CrossTenantReader::MANAGED_BY,
            'nr1Url' => $data['campaigns'] === [] ? null : route('nr1.foreign.show', ['empresa' => $company->id]),
        ]);
    }
}
