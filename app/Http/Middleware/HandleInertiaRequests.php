<?php

namespace App\Http\Middleware;

use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Models\User;
use App\Support\AdminHomeResolver;
use App\Support\CompanyPortal;
use App\Support\Hiring\ActiveHiringProcessCounter;
use App\Support\MetamorfoseDailyQuote;
use App\Support\Notices\UnreadNoticeCounter;
use App\Support\Nr1Shell\Nr1Shell;
use App\Support\Perception\PerceptionWelcome;
use App\Support\WorkspaceManager;
use App\Tenancy\RecordTenantContext;
use App\Tenancy\TenantBrand;
use App\Tenancy\TenantManager;
use App\Tenancy\TenantModules;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(
        private WorkspaceManager $workspaceManager,
    ) {}

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $shareStartedAt = microtime(true);

        $user = $request->user();

        $permissions = [];

        if ($user) {
            // Não usar resolveActiveWorkspace aqui: ensureActiveWorkspace pode devolver company
            // com colunas parciais (id,name); cachear isso quebraria middlewares posteriores.
            $workspace = $this->workspaceManager->ensureActiveWorkspace($user, $request);

            if ($workspace) {
                $user->setActiveWorkspace($workspace);

                if ($workspace->isCompany()) {
                    if ($workspace->relationLoaded('company')) {
                        $workspace->unsetRelation('company');
                    }
                    $workspace->loadMissing(['company', 'permissions']);
                } elseif ($workspace->isTalents()) {
                    $workspace->loadMissing(['adminPermissions']);
                }
            }

            $permissions = $user->permissionMatrixForFrontend();
        }

        $shared = [
            ...parent::share($request),
            'auth' => [
                'user' => $user
                    ? [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'role' => $user->contextRole()->value,
                        'role_label' => $user->contextRole()->label(),
                        'company_id' => $user->contextCompanyId(),
                        'company_name' => $user->contextCompany()?->name,
                        'permissions' => $permissions,
                        'admin_permissions' => $user->isSuperAdmin()
                            ? $user->adminPermissionMatrixForFrontend()
                            : null,
                        'is_owner' => $user->isSuperAdmin() && $user->isOwner(),
                        'admin_home_url' => $user->isSuperAdmin()
                            ? $this->adminHomeUrlFor($user)
                            : null,
                        'can_commercial_settings' => $user->isSuperAdmin()
                            && TenantModules::allowsAdminRoute('admin.comercial.settings.edit')
                            && $user->canAccessAdmin(
                                AdminPermissionModule::ComercialValoresContratos,
                                PermissionAction::View,
                            ),
                        'active_workspace_id' => $workspace?->id,
                        'workspaces' => $this->workspaceManager
                            ->activeWorkspacesFor($user)
                            ->map(static fn ($w) => $w->toFrontendArray())
                            ->values()
                            ->all(),
                    ]
                    : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
                'warning' => fn () => $request->session()->get('warning'),
                'contract_id' => fn () => $request->session()->get('contract_id'),
                'zapsign_sign_url' => fn () => $request->session()->get('zapsign_sign_url'),
                'sale_id' => fn () => $request->session()->get('sale_id'),
                'sale_code' => fn () => $request->session()->get('sale_code'),
                'suggest_updated_contract' => fn () => $request->session()->get('suggest_updated_contract'),
            ],
            // Entradas do painel NR-1: «Pesquisas NR1» (empresa), item «NR-1» do Admin (Talents) e «Oportunidades NR-1» (Comercial); null sem acesso.
            'nr1Shell' => [
                'url' => $this->frame(fn () => Nr1Shell::menuUrl($user)),
                'adminUrl' => $this->frame(fn () => Nr1Shell::adminMenuUrl($user)),
                'opportunitiesUrl' => $this->frame(fn () => Nr1Shell::opportunitiesMenuUrl($user)),
            ],
            'sessionExpiry' => Inertia::always(fn () => $this->sessionMetaForFrontend($request)),
            'portal' => CompanyPortal::shareForRequest($request, $user),
            // Inquilino (Talents na raiz ou parceiro white-label sob prefixo): nome e marca para as telas.
            // Marca e, no inquilino com módulos restritos (PASSEG), os módulos e as rotas do admin liberadas (menu).
            'tenant' => [
                ...TenantBrand::current(),
                'modules' => TenantModules::current(),
                'menu' => TenantModules::menu(),
                'admin_routes' => TenantModules::adminRoutePatterns(),
                'admin_routes_excluded' => TenantModules::excludedAdminRoutePatterns(),
                // Talents agindo sobre cliente da PASSEG: os dados da tela são do inquilino da PASSEG (selo na moldura).
                'record' => app(RecordTenantContext::class)->badge($request),
            ],
            // Boas-vindas do empresário (PRD 7.14): vídeo + questionário até o usuário salvar as respostas; null quando não precisa.
            'welcome' => $this->frame(fn () => app(PerceptionWelcome::class)->sharedPayload($user)),
            'nav' => [
                'unread_notices_count' => $this->frame(fn () => $user
                    ? app(UnreadNoticeCounter::class)->forUser($user)
                    : 0),
                'unread_assigned_leads_count' => $this->frame(fn () => $user
                    ? app(UnreadNoticeCounter::class)->unreadAssignedLeadsForUser($user)
                    : 0),
                'notices_context' => $this->frame(fn () => $user
                    ? (app(UnreadNoticeCounter::class)->contextFor($user)[0]->value ?? null)
                    : null),
                'active_hiring_processes_count' => $this->frame(fn () => $user
                    ? app(ActiveHiringProcessCounter::class)->forUser($user)
                    : 0),
            ],
            'dailyQuote' => $user
                ? app(MetamorfoseDailyQuote::class)->forDate()
                : null,
        ];

        if (config('app.debug') && $request->headers->has('X-Inertia')) {
            Log::debug('[Inertia] HandleInertiaRequests::share()', [
                'path' => $request->path(),
                'share_ms' => round((microtime(true) - $shareStartedAt) * 1000, 2),
            ]);
        }

        return $shared;
    }

    /**
     * Prop adiada da moldura (menu, avisos, boas-vindas): avaliada no inquilino da requisição mesmo quando a página é
     * montada com os dados de outro inquilino (RecordTenantContext); fora disso, só avalia.
     */
    private function frame(Closure $value): Closure
    {
        return fn () => app(TenantManager::class)->inFrame($value);
    }

    private function adminHomeUrlFor(User $user): ?string
    {
        $routeName = app(AdminHomeResolver::class)->routeNameFor($user);

        return $routeName !== null ? route($routeName, absolute: false) : null;
    }

    /**
     * @return array<string, int>|null
     */
    private function sessionMetaForFrontend(Request $request): ?array
    {
        if ($request->user() === null) {
            return null;
        }

        $lifetimeMinutes = (int) config('session.lifetime');
        $warningMinutes = (int) config('session.warning_minutes', 5);
        $lifetimeSeconds = $lifetimeMinutes * 60;

        return [
            'expires_at' => $this->sessionExpiresAtMs($request, $lifetimeSeconds),
            'lifetime_minutes' => $lifetimeMinutes,
            'warning_minutes' => $warningMinutes,
        ];
    }

    private function sessionExpiresAtMs(Request $request, int $lifetimeSeconds): int
    {
        // Cada visita Inertia renova a sessão (janela deslizante). Evita query extra à tabela
        // `sessions` ou TTL no Redis em todo request — o aviso usa margem de minutos.
        return now()->addSeconds($lifetimeSeconds)->getTimestamp() * 1000;
    }
}
