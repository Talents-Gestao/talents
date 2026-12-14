<?php

namespace App\Models;

use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Support\InvitationPassword;
use App\Support\WorkspaceManager;
use App\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Password;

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
        'invitation_sent_at',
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
            'invitation_sent_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'is_commercial' => 'boolean',
            'commission_percent' => 'float',
            'is_owner' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Convites e links de senha são guardados por e-mail (e o convite não expira): ao trocar o e-mail, os do
        // endereço antigo são apagados, senão ficariam órfãos e valeriam para uma conta criada depois com ele.
        static::updating(function (User $user): void {
            if ($user->isDirty('email') && filled($user->getOriginal('email'))) {
                $previous = (clone $user)->forceFill(['email' => $user->getOriginal('email')]);
                Password::broker(InvitationPassword::BROKER)->deleteToken($previous);
            }
        });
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
        if ($this->isOwner()) {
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

    public function canAccessAdmin(AdminPermissionModule $module, PermissionAction $action): bool
    {
        if (! $this->isSuperAdmin()) {
            return false;
        }

        if (! $this->isActive()) {
            return false;
        }

        $talentsWorkspace = $this->talentsWorkspace();
        if ($talentsWorkspace === null) {
            return false;
        }

        // Painel (home): acesso de leitura para qualquer super_admin ativo da Equipe Talents.
        // Evita 403 ao entrar por /dashboard quando a matriz ainda não tem o grant explícito.
        if ($module === AdminPermissionModule::Dashboard && $action === PermissionAction::View) {
            return true;
        }

        // Proprietário Talents: acesso master (não depende da matriz).
        if ($talentsWorkspace->isOwner() || $this->isOwner()) {
            return true;
        }

        if ($module->includedInTeamProfile()) {
            return true;
        }

        $permissions = $talentsWorkspace->relationLoaded('adminPermissions')
            ? $talentsWorkspace->adminPermissions
            : $talentsWorkspace->adminPermissions()->get();

        $hasGrant = static function (string $moduleValue) use ($permissions, $action): bool {
            foreach ($permissions as $p) {
                $mod = $p->module instanceof AdminPermissionModule
                    ? $p->module->value
                    : (string) $p->module;
                $act = $p->action instanceof PermissionAction
                    ? $p->action->value
                    : (string) $p->action;
                if ($mod === $moduleValue && $act === $action->value) {
                    return true;
                }
            }

            return false;
        };

        if ($hasGrant($module->value)) {
            return true;
        }

        // Grants legados (ex.: financeiro) ainda cobrem os submódulos até o backfill.
        foreach ($module->legacyParents() as $parent) {
            if ($hasGrant($parent->value)) {
                return true;
            }
        }

        return false;
    }

    public function hasAllAdminPermissions(): bool
    {
        if (! $this->isSuperAdmin() || ! $this->isActive()) {
            return false;
        }

        $talentsWorkspace = $this->talentsWorkspace();
        if ($talentsWorkspace === null) {
            return false;
        }

        if ($talentsWorkspace->isOwner() || $this->isOwner()) {
            return true;
        }

        $needed = count(AdminPermissionModule::all()) * count(PermissionAction::all());
        $have = $talentsWorkspace->adminPermissions()->count();

        return $have >= $needed;
    }

    /**
     * @return array<string, mixed>
     */
    public function adminPermissionMatrixForFrontend(): array
    {
        if (! $this->isSuperAdmin() || ! $this->isActive()) {
            return [];
        }

        $talentsWorkspace = $this->talentsWorkspace();
        if ($talentsWorkspace === null) {
            return [];
        }

        if ($talentsWorkspace->isOwner() || $this->isOwner()) {
            return ['*' => true];
        }

        $matrix = [];
        $rows = $talentsWorkspace->relationLoaded('adminPermissions')
            ? $talentsWorkspace->adminPermissions
            : $talentsWorkspace->adminPermissions()->get();

        foreach ($rows as $p) {
            $mod = $p->module instanceof AdminPermissionModule
                ? $p->module->value
                : (string) $p->module;
            $act = $p->action instanceof PermissionAction
                ? $p->action->value
                : (string) $p->action;
            $matrix[$mod] ??= [];
            $matrix[$mod][] = $act;
        }

        // Home sempre visível no menu para super_admin ativo (alinhado a canAccessAdmin).
        $matrix[AdminPermissionModule::Dashboard->value] = array_values(array_unique(array_merge(
            $matrix[AdminPermissionModule::Dashboard->value] ?? [],
            [PermissionAction::View->value],
        )));

        // O que já vem no perfil aparece com todas as ações (menu e botões), com ou sem linha gravada.
        foreach (AdminPermissionModule::all() as $module) {
            if ($module->includedInTeamProfile()) {
                $matrix[$module->value] = array_values(array_map(
                    static fn (PermissionAction $action) => $action->value,
                    array_filter(AdminPermissionModule::matrixActions(), $module->allowsAction(...)),
                ));
            }
        }

        foreach ($matrix as $key => $actions) {
            $matrix[$key] = array_values(array_unique($actions));
        }

        // Expõe filhos quando ainda existem grants legados (pré-migration / backfill).
        foreach (AdminPermissionModule::legacyExpansionMap() as $parentValue => $children) {
            if (! isset($matrix[$parentValue])) {
                continue;
            }

            foreach ($children as $child) {
                $matrix[$child->value] = array_values(array_unique(array_merge(
                    $matrix[$child->value] ?? [],
                    $matrix[$parentValue],
                )));
            }
        }

        return $matrix;
    }

    /**
     * @return array<string, mixed>
     */
    public function permissionMatrixForFrontend(): array
    {
        if ($this->isOwner()) {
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
