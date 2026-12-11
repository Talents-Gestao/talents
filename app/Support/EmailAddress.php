<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Forma única de um e-mail de login: sem espaços nas pontas e em minúsculas. Gravação e busca usam esta forma, para
 * «Ana@X.com » e «ana@x.com» serem a mesma conta (contas antigas gravadas com maiúsculas também são achadas).
 */
final class EmailAddress
{
    public static function normalize(mixed $email): string
    {
        return Str::lower(trim((string) $email));
    }

    /**
     * Usuários do inquilino corrente com este e-mail, sem diferença de maiúsculas nem de espaços.
     *
     * @return Builder<User>
     */
    public static function users(mixed $email): Builder
    {
        return User::query()->whereRaw('lower(trim(email)) = ?', [self::normalize($email)]);
    }
}
