<?php

namespace App\Support;

use App\Models\User;
use Symfony\Component\HttpFoundation\Response;

class AdminHomeResolver
{
    public function routeNameFor(User $user): ?string
    {
        // Home do admin: qualquer membro ativo da Equipe (o Painel é sempre liberado, inclusive ao Usuário Talents).
        return $user->isTalentsMember() ? 'admin.dashboard' : null;
    }

    public function urlFor(User $user): string
    {
        $routeName = $this->routeNameFor($user);

        if ($routeName === null) {
            abort(Response::HTTP_FORBIDDEN, 'Sem permissão para aceder ao painel administrativo.');
        }

        return route($routeName, absolute: false);
    }
}
