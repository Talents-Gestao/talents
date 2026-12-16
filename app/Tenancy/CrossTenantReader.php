<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Company;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Leitura cruzada de clientes entre inquilinos (PRD 2.7), de MÃO ÚNICA e SOMENTE LEITURA: a Talents vê as empresas
 * cadastradas na PASSEG, identificadas pela origem; a PASSEG não vê nada da Talents. Usada só nas telas de Clientes e
 * do NR-1 da Talents (lista e ficha da empresa, escolha de empresa, «Criar nova pesquisa» e o painel somente leitura de
 * todas as campanhas da PASSEG — rascunho, em coleta, em revisão e publicada —, montado como o gestor da empresa vê,
 * com as mesmas regras de anonimato e grupo mínimo). Nada aqui grava: as ações sobre esses cadastros continuam exclusivas do /passeg, e o
 * servidor as recusa no admin da Talents ({@see Company::resolveRouteBinding()}).
 */
final class CrossTenantReader
{
    /** Inquilino leitor => inquilinos cujos clientes ele lê. A PASSEG não está como leitora: não lê ninguém. */
    public const READS = [
        'talents' => ['passeg'],
    ];

    /** Aviso discreto das fichas e painéis somente leitura e da recusa (403) de escrita nos clientes de outro inquilino. */
    public const MANAGED_BY = 'Cliente cadastrado pela PASSEG — edição pelo painel da PASSEG';

    /** Aviso do painel somente leitura de uma campanha da PASSEG. */
    public const CAMPAIGN_NOTICE = 'Pesquisa da PASSEG — edição pelo painel da PASSEG';

    public function __construct(private readonly TenantManager $tenants) {}

    /** @return list<string> inquilinos que o inquilino corrente lê (vazio fora da Talents). */
    public function sources(): array
    {
        return array_values(array_filter(
            self::READS[TenantManager::currentKey()] ?? [],
            fn (string $key) => $this->tenants->find($key) !== null,
        ));
    }

    public function readsAny(): bool
    {
        return $this->sources() !== [];
    }

    /** Só a equipe interna do inquilino leitor (nunca usuário de empresa cliente). */
    public function allowedFor(?User $user): bool
    {
        return $user !== null && $user->isSuperAdmin() && $this->readsAny();
    }

    /** Origem de um cadastro para a tela: `own` (do inquilino corrente) ou a chave do inquilino dono. */
    public function originOf(Company $company): string
    {
        $key = (string) $company->getAttribute('tenant_key');

        return $key === '' || $key === TenantManager::currentKey() ? 'own' : $key;
    }

    /** Nome de exibição do inquilino dono (ex.: «PASSEG»). */
    public function label(string $tenantKey): string
    {
        return $this->tenants->find($tenantKey)?->name() ?? strtoupper($tenantKey);
    }

    /**
     * Empresas do inquilino corrente e dos que ele lê, numa consulta só (lista de Clientes com filtro de origem).
     * Sem leitura cruzada, é a consulta normal com o filtro do inquilino.
     *
     * @param  'all'|'own'|string  $origin
     */
    public function companiesQuery(string $origin = 'all'): Builder
    {
        $sources = $this->sources();
        if ($sources === []) {
            return Company::query();
        }

        $keys = match (true) {
            $origin === 'own' => [TenantManager::currentKey()],
            in_array($origin, $sources, true) => [$origin],
            default => [TenantManager::currentKey(), ...$sources],
        };

        // Fora do filtro de propósito: só leitura e só os inquilinos de self::READS (CrossTenantReaderTest).
        return Company::withoutTenantScope()->whereIn('companies.tenant_key', $keys);
    }

    /**
     * Filtro «Origem» da lista de Clientes da Talents sobre {@see companiesQuery()}: `passeg` = cadastros criados na PASSEG
     * mais as empresas da Talents marcadas «Cliente PASSEG»; `talents` = só as da Talents sem a marcação; outro valor
     * não filtra. Fica aqui para o controller não precisar do TenantManager.
     */
    public function filterByOrigin(Builder $query, string $origin): Builder
    {
        return match ($origin) {
            'passeg' => $query->where(fn ($w) => $w->where('companies.tenant_key', '!=', TenantManager::currentKey())->orWhere('companies.is_passeg_client', true)),
            'talents' => $query->where('companies.tenant_key', TenantManager::currentKey())->where('companies.is_passeg_client', false),
            default => $query,
        };
    }

    /**
     * Rota com registro que não existe no inquilino corrente mas existe num inquilino lido (a Talents abrindo, por URL
     * direta, um registro da PASSEG): é cadastro de outro inquilino, somente leitura, e a rota de escrita é recusada
     * com 403 e o aviso, não com um 404 que pareceria registro inexistente. Só para a equipe interna do inquilino leitor.
     */
    public function refuseIfForeign(Model $model, mixed $value, ?string $field = null): void
    {
        $sources = $this->sources();
        $user = auth()->user();
        if ($sources === [] || $user === null || ! $user->isSuperAdmin() || ! TenantManager::appliesTo($model->getTable())) {
            return;
        }

        $exists = $model->newQueryWithoutScopes()
            ->where($field ?? $model->getRouteKeyName(), $value)
            ->whereIn($model->qualifyColumn('tenant_key'), $sources)
            ->exists();

        abort_if($exists, 403, self::MANAGED_BY.'.');
    }

    /** Empresa de um inquilino lido, ou null (também quando é do próprio inquilino ou de um inquilino não lido). */
    public function foreignCompany(int $id): ?Company
    {
        $sources = $this->sources();
        if ($sources === [] || $id <= 0) {
            return null;
        }

        return Company::withoutTenantScope()->whereIn('tenant_key', $sources)->find($id);
    }

    public function isForeignCompany(int $id): bool
    {
        return $this->foreignCompany($id) !== null;
    }

    /**
     * Executa $callback no contexto do inquilino dono da empresa (consultas, presenters e gate daquele inquilino) e
     * volta ao corrente. Só para montar telas de leitura: o callback não deve gravar nada.
     *
     * @template T
     *
     * @param  Closure(Company): T  $callback
     * @return T
     */
    public function readAs(Company $company, Closure $callback): mixed
    {
        $key = (string) $company->getAttribute('tenant_key');
        abort_unless(in_array($key, $this->sources(), true), 404);

        // Garantia de somente leitura: o que o callback gravar por engano é desfeito (transação sempre revertida).
        return $this->tenants->run($key, function () use ($company, $callback) {
            DB::beginTransaction();
            try {
                return $callback(Company::query()->findOrFail($company->id));
            } finally {
                DB::rollBack();
            }
        });
    }

    /**
     * Executa $callback em cada inquilino lido e junta os resultados (listas).
     *
     * @param  Closure(string): iterable<mixed>  $callback
     * @return Collection<int, mixed>
     */
    public function collectFromSources(Closure $callback): Collection
    {
        $items = collect();
        foreach ($this->sources() as $key) {
            $items = $items->merge($this->tenants->run($key, fn () => collect($callback($key))->all()));
        }

        return $items->values();
    }
}
