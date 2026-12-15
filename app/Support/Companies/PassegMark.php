<?php

declare(strict_types=1);

namespace App\Support\Companies;

use App\Models\Company;
use App\Models\User;
use App\Tenancy\TenantBrand;
use App\Tenancy\TenantManager;

/**
 * Marcação visual «Cliente PASSEG» (organização interna da equipe Talents). A cor e o selo das telas do admin da
 * Talents vêm SÓ de `companies.is_passeg_client` (marcada: verde + «PASSEG»; não marcada: roxo da Talents). Nada aqui
 * muda acesso, isolamento ou o que cliente, colaborador ou o admin do /passeg veem: fora do admin da Talents a
 * marcação não existe nas telas, e a empresa marcada abre a mesma ficha de qualquer cliente da Talents.
 */
final class PassegMark
{
    private const PASSEG_TENANT = 'passeg';

    /** Só a equipe interna da Talents (nunca o /passeg, o portal da empresa ou páginas públicas). */
    public static function visibleTo(?User $user): bool
    {
        return $user !== null && $user->isSuperAdmin() && app(TenantManager::class)->current()->isDefault;
    }

    /** Nome de exibição do selo e do filtro («PASSEG»). */
    public static function label(): string
    {
        return app(TenantManager::class)->find(self::PASSEG_TENANT)?->name() ?? 'PASSEG';
    }

    /**
     * Origem de cor da tela: `key` define o verde (`passeg`) ou o roxo (`talents`).
     *
     * @return array{key: string, label: string}
     */
    public static function origin(bool $passeg): array
    {
        return $passeg
            ? ['key' => 'passeg', 'label' => self::label()]
            : ['key' => 'talents', 'label' => TenantBrand::name()];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, true> ids marcados como cliente PASSEG, entre os informados
     */
    public static function markedAmong(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Company::query()
            ->whereIn('id', $ids)
            ->where('is_passeg_client', true)
            ->pluck('id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();
    }
}
