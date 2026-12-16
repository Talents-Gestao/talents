<?php

declare(strict_types=1);

namespace App\Support\Nr1Shell;

use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Models\Company;
use App\Models\Survey;
use App\Models\User;
use App\Support\Companies\PassegMark;
use App\Tenancy\CrossTenantReader;
use Illuminate\Support\Carbon;

/**
 * Criação de campanha NR-1 pelo admin («Criar nova pesquisa»): quem pode, para quais empresas e o que o seletor mostra.
 * O inquilino é filtrado pelos modelos (BelongsToTenant).
 */
final class Nr1CampaignStart
{
    /** A mesma permissão que exclui campanha no admin; só visualizar o NR-1 não basta. */
    public static function allowedFor(User $user): bool
    {
        return $user->isSuperAdmin() && $user->canAccessAdmin(AdminPermissionModule::Companies, PermissionAction::Delete);
    }

    public static function companyEligible(Company $company): bool
    {
        return (bool) $company->is_active && $company->hasNr1Enabled();
    }

    /**
     * Empresas ativas com o módulo NR-1; `href` nulo quando não há modelo ativo vinculado ou setor ativo. Sem setor
     * (`noDepartments`), o item abre o alerta «Cadastre um setor primeiro» e o modal de setores (`departmentsApi`, JSON);
     * `departmentsUrl` leva à edição da empresa com o modal aberto. A criação continua recusada no servidor.
     *
     * @return list<array<string, mixed>>
     */
    public static function companies(): array
    {
        $now = Carbon::now();

        return Company::query()
            ->where('is_active', true)
            ->with([
                'surveys' => fn ($query) => $query->select(['id', 'company_id', 'status', 'ends_at']),
                'surveyTemplates' => fn ($query) => $query->where('is_active', true),
            ])
            ->withCount(['departments as active_departments_count' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->filter(fn (Company $company) => self::companyEligible($company))
            ->map(fn (Company $company) => [
                'id' => (int) $company->id,
                'name' => (string) $company->name,
                'campaigns' => $company->surveys->count(),
                'activeCampaign' => $company->surveys->contains(
                    fn (Survey $survey) => $survey->status === 'active' && ($survey->ends_at === null || $survey->ends_at->greaterThanOrEqualTo($now))
                ),
                'href' => $company->surveyTemplates->isEmpty() || $company->active_departments_count === 0 ? null : route('admin.companies.campaigns.create', $company),
                'noDepartments' => $company->active_departments_count === 0,
                'departmentsUrl' => route('admin.companies.edit', ['company' => $company, 'setores' => 1]),
                'departmentsApi' => route('admin.companies.departments.index', $company),
                'companyUrl' => route('admin.companies.show', $company),
            ])
            ->values()
            ->all();
    }

    /**
     * Seletor «Criar nova pesquisa» na Talents: as próprias e, desabilitadas com o aviso, as clientes da PASSEG (a
     * campanha delas é criada só no /passeg; o servidor recusa por aqui).
     *
     * @return list<array<string, mixed>>
     */
    public static function companiesFor(User $user): array
    {
        $reader = app(CrossTenantReader::class);
        $companies = self::companies();
        if (! $reader->allowedFor($user)) {
            return $companies;
        }

        // Cor e selo só pela marcação «Cliente PASSEG» (empresas lidas da PASSEG contam como PASSEG).
        $marked = PassegMark::markedAmong(array_column($companies, 'id'));
        $own = array_map(fn (array $company) => $company + ['origin' => PassegMark::origin(isset($marked[$company['id']]))], $companies);

        $foreign = $reader->collectFromSources(fn (string $key) => Company::query()
            ->where('is_active', true)
            ->withCount('surveys')
            ->orderBy('name')
            ->get()
            ->filter(fn (Company $company) => self::companyEligible($company))
            ->map(fn (Company $company) => ['id' => (int) $company->id, 'name' => (string) $company->name, 'campaigns' => (int) $company->surveys_count, 'tenant' => $key])
            ->all())
            ->map(fn (array $company) => [
                'id' => $company['id'],
                'name' => $company['name'],
                'campaigns' => $company['campaigns'],
                'activeCampaign' => false,
                'href' => null,
                'companyUrl' => route('admin.companies.foreign.show', $company['id']),
                'managedBy' => CrossTenantReader::MANAGED_BY,
                'origin' => PassegMark::origin(true, true),
            ])
            ->all();

        return collect([...$own, ...$foreign])
            ->sortBy(fn (array $company) => mb_strtolower($company['name']).'|'.$company['id'])
            ->values()
            ->all();
    }
}
