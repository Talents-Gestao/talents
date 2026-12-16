<?php

declare(strict_types=1);

namespace App\Support\Companies;

use App\Models\Company;
use App\Models\User;
use App\Tenancy\CrossTenantReader;
use App\Tenancy\TenantBrand;

/**
 * Marcação visual «Cliente PASSEG» (organização interna da equipe Talents). A cor e o selo das telas do admin da
 * Talents vêm SÓ de `companies.is_passeg_client` (marcada: verde + «PASSEG»; não marcada: roxo da Talents); empresas
 * lidas da PASSEG ({@see CrossTenantReader}) contam como PASSEG. Nada aqui muda acesso, isolamento ou o que cliente,
 * colaborador ou o admin do /passeg veem: fora do admin da Talents a marcação não existe nas telas.
 */
final class PassegMark
{
    /** Só a equipe interna da Talents (nunca o /passeg, o portal da empresa ou páginas públicas). */
    public static function visibleTo(?User $user): bool
    {
        return app(CrossTenantReader::class)->allowedFor($user);
    }

    /**
     * Origem de cor da tela: `key` define o verde (`passeg`) ou o roxo (`talents`); `foreign` marca empresa de outro
     * inquilino (aberta com os dados dele).
     *
     * @return array{key: string, label: string, foreign: bool}
     */
    public static function origin(bool $passeg, bool $foreign = false): array
    {
        return $passeg
            ? ['key' => 'passeg', 'label' => app(CrossTenantReader::class)->label('passeg'), 'foreign' => $foreign]
            : ['key' => 'talents', 'label' => TenantBrand::name(), 'foreign' => $foreign];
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
