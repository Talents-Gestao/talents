<?php

namespace App\Models;

use App\Actions\SyncAdminUserPermissions;
use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Support\WorkspaceManager;
use App\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use BelongsToTenant;

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected ?UserWorkspace $activeWorkspaceCache = null;

    protected $fillable = [
        'name',
        'email',
        'password',
        'password_set_at',
        'role',
        'company_id',
        'is_active',
        'is_commercial',
        'commission_percent',
        'is_owner',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password_set_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'is_commercial' => 'boolean',
            'commission_percent' => 'float',
            'is_owner' => 'boolean',
        ];
    }

    public function setActiveWorkspace(?UserWorkspace $workspace): void
    {
        $this->activeWorkspaceCache = $workspace;
    }

    public function activeWorkspace(): ?UserWorkspace
    {
        if ($this->activeWorkspaceCache) {
            return $this->activeWorkspaceCache;
        }

        $manager = app(WorkspaceManager::class);

        return $this->activeWorkspaceCache = $manager->activeWorkspaceFor($this);
    }

    public function workspaces(): HasMany
    {
        return $this->hasMany(UserWorkspace::class);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeWithActiveTalentsWorkspace(Builder $query): Builder
    {
        return $query->whereHas(
            'workspaces',
            fn (Builder $q) => $q
                ->where('workspace_type', WorkspaceType::Talents)
                ->where('is_active', true),
        );
    }

    /**
     * Acessos ativos de uma empresa: conta ativa e vínculo (workspace) ativo nessa empresa.
     * Fonte única de «quem entra no sistema por esta empresa» (lista de Acessos, líder de Feedbacks).
     * Não usa a coluna legada `users.company_id`: quem foi vinculado a outra empresa continua aqui.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeWithActiveCompanyAccess(Builder $query, int $companyId): Builder
    {
        return $query
            ->where('users.is_active', true)
            ->whereHas(
                'workspaces',
                fn (Builder $q) => $q
                    ->where('workspace_type', WorkspaceType::Company)
                    ->where('company_id', $companyId)
                    ->where('is_active', true),
            );
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Empresa do contexto ativo (workspace company) ou coluna legada.
     */
    public function contextCompany(): ?Company
    {
        $workspace = $this->activeWorkspace();

        if ($workspace?->isCompany()) {
            return $workspace->relationLoaded('company')
                ? $workspace->company
                : $workspace->company()->first();
        }

        if ($this->attributes['company_id'] ?? null) {
            return $this->relationLoaded('company')
                ? $this->getRelation('company')
                : $this->company()->first();
        }

        return null;
    }

    public function permissions(): HasMany
    {
        $workspace = $this->activeWorkspace();

        if ($workspace) {
            return $workspace->permissions();
        }

        return $this->hasMany(UserPermission::class, 'user_workspace_id')
            ->whereRaw('1 = 0');
    }

    public function talentsWorkspace(): ?UserWorkspace
    {
        $active = $this->activeWorkspace();
        if ($active?->isTalents()) {
            return $active;
        }

        return $this->workspaces()
            ->where('workspace_type', WorkspaceType::Talents)
            ->first();
    }

    public function companyWorkspace(?int $companyId = null): ?UserWorkspace
    {
        $query = $this->workspaces()->where('workspace_type', WorkspaceType::Company);

        if ($companyId !== null) {
            $query->where('company_id', $companyId);
        }

        return $query->first();
    }

    public function isActive(): bool
    {
        if (! (bool) $this->is_active) {
            return false;
        }

        $workspace = $this->activeWorkspace();

        return $workspace ? (bool) $workspace->is_active : true;
    }

    public function hasCompletedRegistration(): bool
    {
        return $this->password_set_at !== null;
    }

    public function isCompanyUser(): bool
    {
        return $this->contextRole() === UserRole::CompanyUser;
    }

    public function canAccess(PermissionModule $module, PermissionAction $action): bool
    {
        // Admin Talents (Owner): acesso total aos módulos de qualquer empresa (telas do admin que reaproveitam o portal).
        if ($this->isTalentsAdmin()) {
            return true;
        }

        if (! $this->isActive()) {
            return false;
        }

        $company = $this->contextCompany();

        if (! $company || ! $company->hasModuleEnabled($module)) {
            return false;
        }

        if ($this->isCompanyAdmin()) {
            return true;
        }

        if (! $this->isCompanyUser()) {
            return false;
        }

        // Feedbacks internos: RH e líder (company_user) acedem quando o módulo está ativo.
        if ($module === PermissionModule::Feedbacks) {
            return match ($action) {
                PermissionAction::Delete => $this->permissions()
                    ->where('module', $module->value)
                    ->where('action', $action->value)
                    ->exists(),
                default => true,
            };
        }

        // Acompanhamento: company_user vê, comenta e gerencia o funil; só não cria processos.
        if ($module === PermissionModule::Acompanhamento) {
            return match ($action) {
                PermissionAction::View, PermissionAction::Edit, PermissionAction::Delete => true,
                default => false,
            };
        }

        // Férias: apenas administradores da empresa (company_admin já retornou true acima).
        if ($module === PermissionModule::Ferias) {
            return false;
        }

        return $this->permissions()
            ->where('module', $module->value)
            ->where('action', $action->value)
            ->exists();
    }

    /**
     * Membro da Equipe Talents: super_admin com conta ativa e vínculo Talents ativo. Entra no /admin (Painel sempre
     * liberado); o resto depende do perfil: Admin Talents (Owner, acesso total) ou Usuário (só o que a matriz liberar).
     */
    public function isTalentsMember(): bool
    {
        if (! $this->isSuperAdmin() || ! $this->isActive()) {
            return false;
        }

        $talentsWorkspace = $this->talentsWorkspace();

        return $talentsWorkspace !== null && (bool) $talentsWorkspace->is_active;
    }

    /**
     * Admin Talents: membro ativo da Equipe marcado como Owner (`is_owner`). Acesso total, a todas as empresas e a
     * módulos futuros, sem consultar a matriz; é o único que acessa a Equipe e concede ou revoga permissões. O step-up
     * de MFA das ações sensíveis do NR-1 continua valendo à parte (middleware `mfa:stepup`).
     */
    public function isTalentsAdmin(): bool
    {
        return $this->isTalentsMember() && $this->ownsTalentsWorkspace();
    }

    /** Owner pelo vínculo Talents (mesmo com outro vínculo em foco) ou pelo vínculo ativo, como antes. */
    private function ownsTalentsWorkspace(): bool
    {
        return (bool) $this->talentsWorkspace()?->isOwner() || $this->isOwner();
    }

    /**
     * Acesso às telas do /admin. Admin Talents (Owner): tudo. Usuário (Talents): o Painel e o que a matriz
     * (admin_user_permissions) liberar, incluindo grants legados que cobrem os submódulos. Administrador da empresa e
     * Usuário da empresa nunca entram no /admin.
     */
    public function canAccessAdmin(AdminPermissionModule $module, PermissionAction $action): bool
    {
        if (! $this->isTalentsMember()) {
            return false;
        }

        // Painel (home): leitura para qualquer membro ativo da Equipe, mesmo sem grant explícito.
        if ($module === AdminPermissionModule::Dashboard && $action === PermissionAction::View) {
            return true;
        }

        if ($this->ownsTalentsWorkspace()) {
            return true;
        }

        // Equipe (conceder e revogar permissões): só o Owner, nem com grant gravado.
        if ($module->isOwnerOnly()) {
            return false;
        }

        $talentsWorkspace = $this->talentsWorkspace();
        $permissions = $talentsWorkspace->relationLoaded('adminPermissions')
            ? $talentsWorkspace->adminPermissions
            : $talentsWorkspace->adminPermissions()->get();

        $hasGrant = static function (string $moduleValue) use ($permissions, $action): bool {
            foreach ($permissions as $p) {
                $mod = $p->module instanceof AdminPermissionModule ? $p->module->value : (string) $p->module;
                $act = $p->action instanceof PermissionAction ? $p->action->value : (string) $p->action;
                if ($mod === $moduleValue && $act === $action->value) {
                    return true;
                }
            }

            return false;
        };

        if ($hasGrant($module->value)) {
            return true;
        }

        // Grants legados (ex.: financeiro) ainda cobrem os submódulos.
        foreach ($module->legacyParents() as $parent) {
            if ($hasGrant($parent->value)) {
                return true;
            }
        }

        return false;
    }

    public function hasAllAdminPermissions(): bool
    {
        if (! $this->isTalentsMember()) {
            return false;
        }

        if ($this->ownsTalentsWorkspace()) {
            return true;
        }

        $needed = count(SyncAdminUserPermissions::allGrants());

        return $this->talentsWorkspace()->adminPermissions()->count() >= $needed;
    }

    /**
     * Permissões do /admin para o front (useAdminPermissions): `*` só para o Admin Talents (Owner); para o Usuário
     * (Talents), a matriz gravada, com o Painel sempre visível e os grants legados expandidos para os submódulos.
     *
     * @return array<string, mixed>
     */
    public function adminPermissionMatrixForFrontend(): array
    {
        if (! $this->isTalentsMember()) {
            return [];
        }

        if ($this->ownsTalentsWorkspace()) {
            return ['*' => true];
        }

        $talentsWorkspace = $this->talentsWorkspace();
        $rows = $talentsWorkspace->relationLoaded('adminPermissions')
            ? $talentsWorkspace->adminPermissions
            : $talentsWorkspace->adminPermissions()->get();

        $matrix = [];
        foreach ($rows as $p) {
            $mod = $p->module instanceof AdminPermissionModule ? $p->module->value : (string) $p->module;
            $act = $p->action instanceof PermissionAction ? $p->action->value : (string) $p->action;
            $matrix[$mod] ??= [];
            $matrix[$mod][] = $act;
        }

        // Painel sempre visível (alinhado a canAccessAdmin).
        $matrix[AdminPermissionModule::Dashboard->value] = array_merge(
            $matrix[AdminPermissionModule::Dashboard->value] ?? [],
            [PermissionAction::View->value],
        );

        // Grants legados expõem os submódulos (alinhado a legacyParents em canAccessAdmin).
        foreach (AdminPermissionModule::legacyExpansionMap() as $parentValue => $children) {
            if (! isset($matrix[$parentValue])) {
                continue;
            }
            foreach ($children as $child) {
                $matrix[$child->value] = array_merge($matrix[$child->value] ?? [], $matrix[$parentValue]);
            }
        }

        foreach (AdminPermissionModule::all() as $module) {
            if ($module->isOwnerOnly()) {
                unset($matrix[$module->value]);
            }
        }

        foreach ($matrix as $key => $actions) {
            $matrix[$key] = array_values(array_unique($actions));
        }

        return $matrix;
    }

    /**
     * @return array<string, mixed>
     */
    public function permissionMatrixForFrontend(): array
    {
        if ($this->isTalentsAdmin()) {
            return ['*' => true];
        }

        if ($this->isSuperAdmin()) {
            return [];
        }

        $company = $this->contextCompany();

        if (! $company) {
            return [];
        }

        $active = $company->activePermissionModuleValues();

        if ($this->isCompanyAdmin()) {
            $matrix = [];
            foreach ($active as $modVal) {
                $module = PermissionModule::from($modVal);
                $matrix[$modVal] = array_values(array_map(
                    static fn (PermissionAction $action) => $action->value,
                    array_filter(
                        PermissionAction::forCompanyMatrix(),
                        static fn (PermissionAction $action) => $action->allowedFor($module),
                    ),
                ));
            }

            return $matrix;
        }

        if (! $this->isCompanyUser()) {
            return [];
        }

        $matrix = [];
        $rows = $this->relationLoaded('permissions')
            ? $this->permissions
            : $this->permissions()->get();

        foreach ($rows as $p) {
            if (! in_array($p->module->value, $active, true)) {
                continue;
            }
            $matrix[$p->module->value] ??= [];
            $matrix[$p->module->value][] = $p->action->value;
        }

        // Alinhado a canAccess(): company_user gerencia o funil; Create só company_admin / Talents.
        if (in_array(PermissionModule::Acompanhamento->value, $active, true)) {
            $matrix[PermissionModule::Acompanhamento->value] = array_values(array_unique(array_merge(
                $matrix[PermissionModule::Acompanhamento->value] ?? [],
                [
                    PermissionAction::View->value,
                    PermissionAction::Edit->value,
                    PermissionAction::Delete->value,
                ],
            )));
        }

        foreach ($matrix as $key => $actions) {
            $matrix[$key] = array_values(array_unique($actions));
        }

        return $matrix;
    }

    public function isSuperAdmin(): bool
    {
        return $this->contextRole() === UserRole::SuperAdmin;
    }

    /**
     * Owner da Equipe Talents (perfil Admin Talents): `is_owner` do vínculo ativo, ou da coluna do usuário quando não há
     * vínculo em foco. Só vale no vínculo Talents (UserWorkspace::isOwner).
     */
    public function isOwner(): bool
    {
        $workspace = $this->activeWorkspace();

        if ($workspace) {
            return $workspace->isOwner();
        }

        return (bool) $this->is_owner;
    }

    public function isCompanyAdmin(): bool
    {
        return $this->contextRole() === UserRole::CompanyAdmin;
    }

    public function belongsToCompany(): bool
    {
        return in_array($this->contextRole(), [UserRole::CompanyAdmin, UserRole::CompanyUser], true);
    }

    public function contextRole(): UserRole
    {
        $workspace = $this->activeWorkspace();

        if ($workspace) {
            return $workspace->role;
        }

        return $this->role;
    }

    public function contextCompanyId(): ?int
    {
        $workspace = $this->activeWorkspace();

        if ($workspace?->isCompany()) {
            return $workspace->company_id;
        }

        return $this->attributes['company_id'] ?? null;
    }

    public function getAttribute($key): mixed
    {
        if ($key === 'company_id') {
            $workspace = $this->activeWorkspace();

            if ($workspace?->isCompany()) {
                return $workspace->company_id;
            }
        }

        return parent::getAttribute($key);
    }
}
