<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Models\User;
use App\Models\UserWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class WorkspaceManager
{
    public const SESSION_KEY = 'active_workspace_id';

    public const EXTERNAL_REVIEW_UNAVAILABLE = 'Acesso não disponível: a revisão externa de documentos foi encerrada. Em caso de dúvida, fale com a Talents.';

    private const REQUEST_WORKSPACE_ATTRIBUTE = 'talents.active_workspace';

    /**
     * @return Collection<int, UserWorkspace>
     */
    public function activeWorkspacesFor(User $user): Collection
    {
        return $user->workspaces()
            ->where('is_active', true)
            // Vínculo de revisor externo: o fluxo foi removido em 04/12/2026; o registro fica, sem acesso.
            ->where('workspace_type', '!=', WorkspaceType::ExternalReview)
            ->with('company:id,name')
            ->orderBy('workspace_type')
            ->orderBy('id')
            ->get();
    }

    public function activeWorkspaceFor(User $user, ?Request $request = null): ?UserWorkspace
    {
        $request ??= request();

        if (! $request || ! $request->hasSession()) {
            return null;
        }

        $workspaceId = $request->session()->get(self::SESSION_KEY);

        if (! $workspaceId) {
            return null;
        }

        return $user->workspaces()
            ->where('id', $workspaceId)
            ->where('is_active', true)
            ->where('workspace_type', '!=', WorkspaceType::ExternalReview)
            ->with(['company', 'permissions'])
            ->first();
    }

    public function selectWorkspace(User $user, UserWorkspace $workspace, Request $request): void
    {
        abort_unless($workspace->user_id === $user->id && $workspace->is_active, 403);

        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $workspace->id);
            // Evita ficar preso a um «intended» do outro ambiente (admin ↔ cliente). Um destino do mesmo ambiente (ex.:
            // o link direto de um e-mail para o painel NR-1) é mantido, e sempre como CAMINHO RELATIVO interno: depois do
            // login, a pessoa cai nele, nunca num site externo.
            $intended = $request->session()->get('url.intended');
            $path = is_string($intended) ? self::internalPath($intended, $request->root()) : null;
            if ($path !== null && self::intendedFits($workspace, $path)) {
                $request->session()->put('url.intended', $path);
            } else {
                $request->session()->forget('url.intended');
            }
        }

        $user->setActiveWorkspace($workspace);
        $this->syncLegacyUserColumns($user, $workspace);
    }

    /**
     * Caminho relativo interno a partir do destino guardado, ou null. O Laravel guarda o destino como URL absoluta do
     * próprio sistema: só ela (mesmo esquema e host da requisição) é reduzida ao caminho. Depois disso só passa o que
     * começa com uma única "/", sem "//", sem "\", sem esquema (http:, javascript:…) e sem caractere de controle.
     */
    public static function internalPath(string $intended, string $root): ?string
    {
        $root = rtrim($root, '/');
        if ($root !== '' && ($intended === $root || str_starts_with($intended, $root.'/') || str_starts_with($intended, $root.'?'))) {
            $intended = substr($intended, strlen($root));
            $intended = $intended === '' || $intended[0] !== '/' ? '/'.$intended : $intended;
        }

        $unsafe = ! str_starts_with($intended, '/')
            || str_starts_with($intended, '//')
            || str_contains($intended, '\\')
            || preg_match('~^/*[a-z][a-z0-9+.\-]*:~i', $intended) === 1
            || stripos($intended, 'http') === 1
            || preg_match('~[\x00-\x1F\x7F]~', $intended) === 1;

        return $unsafe ? null : $intended;
    }

    /**
     * O destino (caminho relativo interno, ver internalPath) pertence ao ambiente escolhido? Talents: admin e painel
     * NR-1; empresa: portal e painel NR-1. Qualquer coisa que não seja caminho relativo interno é recusada.
     */
    public static function intendedFits(UserWorkspace $workspace, string $intended): bool
    {
        if (self::internalPath($intended, '') !== $intended) {
            return false;
        }

        $path = (string) (parse_url($intended, PHP_URL_PATH) ?? '');
        $prefixes = match (true) {
            $workspace->isTalents() => ['/admin', '/nr1'],
            $workspace->isExternalReview() => [],
            default => ['/client', '/nr1'],
        };

        foreach ($prefixes as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Conta de revisor externo (fluxo removido em 04/12/2026): papel de revisor ou só vínculos de revisão externa, sem
     * nenhum vínculo ativo da Talents ou de empresa.
     */
    public function isExternalReviewerOnly(User $user): bool
    {
        if ($this->activeWorkspacesFor($user)->isNotEmpty()) {
            return false;
        }

        return $user->role === UserRole::ExternalReviewer
            || $user->workspaces()->where('workspace_type', WorkspaceType::ExternalReview)->exists();
    }

    public function clearSelection(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }
    }

    public function redirectAfterLogin(User $user, Request $request): RedirectResponse
    {
        $workspaces = $this->activeWorkspacesFor($user);

        if ($workspaces->isEmpty()) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Esta conta não possui nenhum ambiente de acesso ativo.',
            ]);
        }

        if ($workspaces->count() === 1) {
            $this->selectWorkspace($user, $workspaces->first(), $request);

            return $this->redirectForWorkspace($user, $workspaces->first());
        }

        $this->clearSelection($request);

        return redirect()->route('workspaces.select');
    }

    public function redirectForWorkspace(User $user, UserWorkspace $workspace): RedirectResponse
    {
        if ($workspace->isTalents()) {
            return redirect()->intended(app(AdminHomeResolver::class)->urlFor($user));
        }

        return redirect()->intended(route('client.dashboard', absolute: false));
    }

    /**
     * Resolve workspace ativo uma vez por request HTTP (evita queries duplicadas).
     */
    public function resolveActiveWorkspace(User $user, Request $request): ?UserWorkspace
    {
        if ($request->attributes->has(self::REQUEST_WORKSPACE_ATTRIBUTE)) {
            $workspace = $request->attributes->get(self::REQUEST_WORKSPACE_ATTRIBUTE);

            if ($workspace instanceof UserWorkspace) {
                $user->setActiveWorkspace($workspace);
            }

            return $workspace instanceof UserWorkspace ? $workspace : null;
        }

        $workspace = $this->ensureActiveWorkspace($user, $request);

        if ($workspace instanceof UserWorkspace) {
            $request->attributes->set(self::REQUEST_WORKSPACE_ATTRIBUTE, $workspace);
        }

        return $workspace;
    }

    /**
     * Garante workspace ativo na sessão; redireciona para seleção se necessário.
     */
    public function ensureActiveWorkspace(User $user, Request $request): ?UserWorkspace
    {
        if ($request->hasSession()) {
            $workspace = $this->activeWorkspaceFor($user, $request);

            if ($workspace) {
                $user->setActiveWorkspace($workspace);

                return $workspace;
            }
        }

        $workspaces = $this->activeWorkspacesFor($user);

        if ($workspaces->isEmpty()) {
            return null;
        }

        if ($workspaces->count() === 1) {
            $only = $workspaces->first();
            $this->selectWorkspace($user, $only, $request);

            return $only;
        }

        return null;
    }

    public function talentsWorkspaceFor(User $user): ?UserWorkspace
    {
        return $user->workspaces()
            ->where('workspace_type', WorkspaceType::Talents)
            ->first();
    }

    public function companyWorkspaceFor(User $user, int $companyId): ?UserWorkspace
    {
        return $user->workspaces()
            ->where('workspace_type', WorkspaceType::Company)
            ->where('company_id', $companyId)
            ->first();
    }

    /** Vínculo Talents: `is_owner` = Admin Talents (acesso total); sem ele, Usuário (acesso pela matriz). */
    public function createTalentsWorkspace(User $user, bool $isOwner = false, bool $isActive = true): UserWorkspace
    {
        return UserWorkspace::create([
            'user_id' => $user->id,
            'workspace_type' => WorkspaceType::Talents,
            'company_id' => null,
            'role' => UserRole::SuperAdmin,
            'is_owner' => $isOwner,
            'is_active' => $isActive,
        ]);
    }

    public function createCompanyWorkspace(
        User $user,
        int $companyId,
        UserRole $role,
        bool $isActive = true,
    ): UserWorkspace {
        return UserWorkspace::create([
            'user_id' => $user->id,
            'workspace_type' => WorkspaceType::Company,
            'company_id' => $companyId,
            'role' => $role,
            'is_active' => $isActive,
        ]);
    }

    public function syncLegacyUserColumns(User $user, ?UserWorkspace $primary = null): void
    {
        $primary ??= $user->workspaces()
            ->orderByRaw("CASE workspace_type WHEN '".WorkspaceType::Company->value."' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->first();

        if (! $primary) {
            return;
        }

        $user->forceFill([
            'role' => $primary->role,
            'company_id' => $primary->isCompany() ? $primary->company_id : null,
            'is_owner' => $primary->isTalents() && $primary->isOwner(),
        ])->saveQuietly();
    }
}
