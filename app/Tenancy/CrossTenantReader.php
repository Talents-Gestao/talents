<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Company;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Clientes de outro inquilino na Talents (PRD 2.7), de MÃO ÚNICA: a equipe interna da Talents vê e opera os clientes da
 * PASSEG em todo o sistema (listas misturadas, identificadas pela origem; ficha, edição, NR-1, ações), com os dados no
 * contexto da PASSEG ({@see RecordTenantContext}, {@see TenantManager::runData()}); a PASSEG não vê nada da Talents.
 * O inquilino leitor é o da moldura da requisição ({@see TenantManager::frame()}): dentro de uma ação sobre dados da
 * PASSEG a equipe continua sendo a da Talents.
 */
final class CrossTenantReader
{
    /** Inquilino leitor => inquilinos cujos clientes ele lê e opera. A PASSEG não está como leitora: não alcança ninguém. */
    public const READS = [
        'talents' => ['passeg'],
    ];

    public function __construct(private readonly TenantManager $tenants) {}

    /** @return list<string> inquilinos que o inquilino da moldura lê (vazio fora da Talents). */
    public function sources(): array
    {
        return array_values(array_filter(
            self::READS[$this->frameKey()] ?? [],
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

    /** Origem de um cadastro para a tela: `own` (do inquilino da moldura) ou a chave do inquilino dono. */
    public function originOf(Model $record): string
    {
        $key = (string) $record->getAttribute('tenant_key');

        return $key === '' || $key === $this->frameKey() ? 'own' : $key;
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
            $origin === 'own' => [$this->frameKey()],
            in_array($origin, $sources, true) => [$origin],
            default => [$this->frameKey(), ...$sources],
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
            'passeg' => $query->where(fn ($w) => $w->where('companies.tenant_key', '!=', $this->frameKey())->orWhere('companies.is_passeg_client', true)),
            'talents' => $query->where('companies.tenant_key', $this->frameKey())->where('companies.is_passeg_client', false),
            default => $query,
        };
    }

    /**
     * Executa $callback com os dados do inquilino dono do registro (filtro, chave, disco, cache), mantendo a moldura e
     * as URLs da requisição ({@see TenantManager::runData()}); registro do próprio inquilino só executa. Ex.: o
     * administrador de cadastro de um cliente da PASSEG na lista de Clientes da Talents.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function within(Model $record, Closure $callback): mixed
    {
        $key = $this->originOf($record);
        if ($key === 'own') {
            return $callback();
        }
        abort_unless(in_array($key, $this->sources(), true), 404);

        return $this->tenants->runData($key, fn () => $callback());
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
            // Só os dados trocam: links montados aqui seguem na raiz da Talents (TenantAwareUrlGenerator).
            $items = $items->merge($this->tenants->runData($key, fn () => collect($callback($key))->all()));
        }

        return $items->values();
    }

    private function frameKey(): string
    {
        return $this->tenants->frame()->key;
    }
}
