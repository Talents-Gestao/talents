<?php

namespace App\Support;

use App\Models\User;
use Symfony\Component\HttpFoundation\Response;

class AdminHomeResolver
{
    public function routeNameFor(User $user): ?string
    {
        // Só o Admin Talents tem a home do admin.
        return $user->isTalentsAdmin() ? 'admin.dashboard' : null;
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
