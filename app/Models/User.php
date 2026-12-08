<?php

namespace App\Models;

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
        // Admin Talents: acesso total aos módulos de qualquer empresa (telas do admin que reaproveitam o portal).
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
     * Admin Talents: super_admin com conta ativa e vínculo Talents ativo. Um dos três perfis internos (com
     * Administrador da empresa e Usuário) e o único que entra no /admin. Tem acesso total, a todas as empresas e a
     * módulos futuros: não depende de `is_owner` nem da matriz de permissões (admin_user_permissions). O step-up de
     * MFA das ações sensíveis do NR-1 continua valendo à parte (middleware `mfa:stepup`).
     */
    public function isTalentsAdmin(): bool
    {
        if (! $this->isSuperAdmin() || ! $this->isActive()) {
            return false;
        }

        $talentsWorkspace = $this->talentsWorkspace();

        return $talentsWorkspace !== null && (bool) $talentsWorkspace->is_active;
    }

    /**
     * Acesso às telas do /admin. Só o Admin Talents entra, em qualquer módulo e ação; Administrador da empresa e
     * Usuário nunca entram no /admin, nem com permissão concedida.
     */
    public function canAccessAdmin(AdminPermissionModule $module, PermissionAction $action): bool
    {
        return $this->isTalentsAdmin();
    }

    /**
     * Permissões do /admin para o front (useAdminPermissions): acesso total para o Admin Talents; vazio para os demais.
     *
     * @return array<string, mixed>
     */
    public function adminPermissionMatrixForFrontend(): array
    {
        return $this->isTalentsAdmin() ? ['*' => true] : [];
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
