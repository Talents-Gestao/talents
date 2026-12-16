<?php

declare(strict_types=1);

namespace App\Support\Nr1Shell;

use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Models\Company;
use App\Models\Survey;
use App\Models\User;
use App\Support\Companies\PassegMark;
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
     * Empresas ativas com o módulo NR-1; `href` nulo quando não há modelo ativo vinculado (o item fica desabilitado).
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
                'href' => $company->surveyTemplates->isEmpty() ? null : route('admin.companies.campaigns.create', $company),
                'companyUrl' => route('admin.companies.show', $company),
            ])
            ->values()
            ->all();
    }

    /**
     * Seletor «Criar nova pesquisa»: as empresas do inquilino, com a cor da marcação «Cliente PASSEG» para a equipe
     * da Talents.
     *
     * @return list<array<string, mixed>>
     */
    public static function companiesFor(User $user): array
    {
        $companies = self::companies();
        if (! PassegMark::visibleTo($user)) {
            return $companies;
        }

        $marked = PassegMark::markedAmong(array_column($companies, 'id'));

        return array_map(fn (array $company) => $company + ['origin' => PassegMark::origin(isset($marked[$company['id']]))], $companies);
    }
}
