<?php

namespace App\Http\Middleware;

use App\Enums\WorkspaceType;
use App\Support\WorkspaceManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function __construct(
        private WorkspaceManager $workspaceManager,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(Response::HTTP_FORBIDDEN);
        }

        $workspace = $this->workspaceManager->resolveActiveWorkspace($user, $request);

        if (! $workspace) {
            if ($this->workspaceManager->activeWorkspacesFor($user)->isEmpty()) {
                abort(Response::HTTP_FORBIDDEN);
            }

            return redirect()->route('workspaces.select');
        }

        // Só a Equipe Talents entra no /admin (Admin Talents e Usuário Talents): vínculo Talents de super_admin, conta e
        // vínculo ativos. Cada tela confere a matriz (admin.can). Administrador da empresa e Usuário da empresa nunca passam.
        if ($workspace->workspace_type !== WorkspaceType::Talents || ! $workspace->isSuperAdmin() || ! $user->isTalentsMember()) {
            abort(Response::HTTP_FORBIDDEN);
        }

        // Obrigatoriedade geral de MFA no login: atrás de configuração, desligada por padrão.
        if (config('mfa.required_at_login')) {
            return app(EnsureMfa::class)->handle($request, $next, 'login');
        }

        return $next($request);
    }
}
