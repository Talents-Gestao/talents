<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ResendUserInvitation;
use App\Actions\SyncUserPermissions;
use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Models\UserWorkspace;
use App\Support\WorkspaceManager;
use App\Tenancy\Tenant;
use App\Tenancy\TenantAccessProvisioner;
use App\Tenancy\TenantAccessProvisioningException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CompanyUserController extends Controller
{
    public function __construct(
        private SyncUserPermissions $syncUserPermissions,
        private ResendUserInvitation $resendUserInvitation,
        private WorkspaceManager $workspaceManager,
        private TenantAccessProvisioner $tenantAccess,
    ) {}

    public function index(Company $company): Response
    {
        $users = $this->companyUsersQuery($company)->get();
        // «Ativo» = mesma fonte do líder de Feedbacks e demais seletores: conta ativa e vínculo ativo na empresa.
        $activeIds = User::query()->withActiveCompanyAccess($company->id)->pluck('users.id')->flip();
        $tenant = $this->tenantAccess->linkedTenantFor($company);
        $tenantState = $tenant ? $this->tenantAccess->states($company, $users) : null;

        return Inertia::render('Admin/Companies/Users/Index', [
            'company' => $company->only('id', 'name'),
            'linkedTenantName' => $tenant?->name(),
            // Só para a empresa vinculada (PASSEG): endereço, o que «Sincronizar» faria e quem é o Owner de lá.
            'tenantAccess' => $tenant ? [
                'name' => $tenant->name(),
                'address' => preg_replace('#^https?://#', '', url($tenant->basePath())),
                'plan' => $this->tenantAccess->plan($company),
                'owner_user_id' => $tenantState['owner'],
            ] : null,
            'users' => $users->map(function (User $u) use ($activeIds, $tenantState) {
                $workspace = $u->workspaces->first();

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $workspace?->role->value ?? $u->role->value,
                    'is_active' => $activeIds->has($u->id),
                    'pending_registration' => ! $u->hasCompletedRegistration(),
                    'tenant_state' => $tenantState['states'][$u->id] ?? null,
                    // Coluna «Convite»: senha definida, quando o último convite saiu, ou não enviado.
                    'invitation' => $u->hasCompletedRegistration()
                        ? 'Senha definida'
                        : ($u->invitation_sent_at
                            ? 'Enviado em '.$u->invitation_sent_at->timezone('America/Sao_Paulo')->format('d/m H:i')
                            : 'Não enviado'),
                ];
            }),
        ]);
    }

    public function create(Company $company): Response
    {
        return Inertia::render('Admin/Companies/Users/Form', [
            'mode' => 'create',
            'company' => $company->only('id', 'name'),
            'linkedTenantName' => $this->tenantAccess->linkedTenantFor($company)?->name(),
            'user' => null,
            ...$this->sharedFormProps($company),
        ]);
    }

    public function store(Request $request, Company $company): RedirectResponse
    {
        $validated = $this->validatedUserPayload($request, null, $company);
        $role = UserRole::from($validated['role']);
        $active = $validated['is_active'] ?? true;

        // Acesso e login no inquilino vinculado (empresa PASSEG) nascem juntos: se o provisionamento falhar, nada fica.
        try {
            [$user, $mailMessage, $provisioned] = DB::transaction(function () use ($request, $validated, $company, $role, $active) {
                $existingUser = User::query()->where('email', $validated['email'])->first();

                if ($existingUser) {
                    if ($this->workspaceManager->companyWorkspaceFor($existingUser, $company->id)) {
                        throw ValidationException::withMessages([
                            'email' => 'Este e-mail já está vinculado a esta empresa.',
                        ]);
                    }

                    $existingUser->update(['name' => $validated['name']]);
                    $workspace = $this->workspaceManager->createCompanyWorkspace($existingUser, $company->id, $role, $active);
                    $user = $existingUser;
                    $mailMessage = ' Acesso vinculado à empresa (conta existente reutilizada).';
                } else {
                    $user = User::create([
                        'name' => $validated['name'],
                        'email' => $validated['email'],
                        'password' => Hash::make(Str::password(32)),
                        'role' => $role,
                        'company_id' => $company->id,
                        'email_verified_at' => now(),
                        'is_active' => $active,
                    ]);
                    $workspace = $this->workspaceManager->createCompanyWorkspace($user, $company->id, $role, $active);
                    $mailMessage = ' Acesso criado.';
                }

                if ($workspace->isCompanyUser()) {
                    $this->syncUserPermissions->execute($workspace, $company, $validated['permissions'] ?? []);
                }

                $this->workspaceManager->syncLegacyUserColumns($user);

                $provisioned = $this->tenantAccess->provision($user, $company, $active, $request->user());

                return [$user, $mailMessage, $provisioned];
            });
        } catch (TenantAccessProvisioningException $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return redirect()->back()->withInput()
                ->with('error', 'O acesso não foi criado: não foi possível criar o login no sistema vinculado. Erro: '.$e->getMessage());
        }

        // E-mails na hora (síncronos): o Acesso já está salvo; falha de envio não o desfaz, só vira alerta.
        $portal = $this->sendPortalInvitation($user, $company);
        $system = $this->sendTenantInvitation($provisioned);
        [$level, $message] = $this->creationMessage($user->email, $portal, $system, $provisioned, trim($mailMessage));

        return redirect()
            ->route('admin.companies.users.index', $company)
            ->with($level, $message);
    }

    /**
     * Convite do portal (definir senha). Não envia de novo se já existe convite pendente (conta reutilizada).
     *
     * @return 'sent'|'failed'|'pending'|'not_needed'
     */
    private function sendPortalInvitation(User $user, Company $company): string
    {
        if ($user->hasCompletedRegistration()) {
            return 'not_needed';
        }
        if ($user->invitation_sent_at !== null) {
            return 'pending';
        }

        try {
            $this->resendUserInvitation->execute($user, $company);

            return 'sent';
        } catch (\Throwable $e) {
            report($e);

            return 'failed';
        }
    }

    /**
     * Convite do sistema vinculado (PASSEG), só para o login recém-criado.
     *
     * @param  array{tenant: Tenant, user: User, created: bool, owner: bool}|null  $provisioned
     * @return 'sent'|'failed'|'not_needed'
     */
    private function sendTenantInvitation(?array $provisioned): string
    {
        if ($provisioned === null || ! $provisioned['created']) {
            return 'not_needed';
        }

        try {
            $this->tenantAccess->sendInvitation($provisioned);

            return 'sent';
        } catch (\Throwable $e) {
            report($e);

            return 'failed';
        }
    }

    /**
     * @param  array{tenant: Tenant, user: User, created: bool, owner: bool}|null  $provisioned
     * @return array{0: 'success'|'warning', 1: string}
     */
    private function creationMessage(string $email, string $portal, string $system, ?array $provisioned, string $base): array
    {
        if ($portal === 'failed' || $system === 'failed') {
            return ['warning', "Acesso criado, mas não foi possível enviar o e-mail para {$email}. Use \"Reenviar convite\" ou tente novamente em instantes."];
        }

        $systemName = $provisioned !== null ? $provisioned['tenant']->name() : '';
        $message = match (true) {
            $portal === 'sent' && $system === 'sent' => "Acesso criado. Enviamos o convite do portal e o convite do sistema {$systemName} para {$email}.",
            $portal === 'sent' => "Acesso criado. Enviamos o e-mail para definir a senha para {$email}.",
            $system === 'sent' => "Acesso criado. Enviamos o convite do sistema {$systemName} para {$email}.",
            $portal === 'pending' => "Acesso criado. {$email} já tem um convite pendente; não enviamos outro.",
            default => $base,
        };

        return ['success', $message];
    }

    public function edit(Company $company, User $user): Response
    {
        $workspace = $this->assertCompanyWorkspace($company, $user);
        $workspace->load('permissions');

        $initialPermissions = $workspace->permissions->map(fn ($p) => [
            'module' => $p->module->value,
            'action' => $p->action->value,
        ])->values()->all();

        return Inertia::render('Admin/Companies/Users/Form', [
            'mode' => 'edit',
            'company' => $company->only('id', 'name'),
            'linkedTenantName' => $this->tenantAccess->linkedTenantFor($company)?->name(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $workspace->role->value,
                'is_active' => (bool) $workspace->is_active,
                'permissions' => $initialPermissions,
            ],
            ...$this->sharedFormProps($company),
        ]);
    }

    public function update(Request $request, Company $company, User $user): RedirectResponse
    {
        $workspace = $this->assertCompanyWorkspace($company, $user);

        $validated = $this->validatedUserPayload($request, $user, $company);

        $this->assertKeepsAtLeastOneActiveAdmin($company, $workspace, $validated);

        try {
            $provisioned = DB::transaction(function () use ($request, $company, $user, $workspace, $validated) {
                $user->update([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                ]);

                $workspace->update([
                    'role' => UserRole::from($validated['role']),
                    'is_active' => $validated['is_active'] ?? $workspace->is_active,
                ]);

                if ($workspace->isCompanyUser()) {
                    $this->syncUserPermissions->execute($workspace, $company, $validated['permissions'] ?? []);
                } else {
                    $workspace->permissions()->delete();
                }

                $this->workspaceManager->syncLegacyUserColumns($user);

                return $this->tenantAccess->sync($user->fresh(), $company, (bool) $workspace->is_active, $request->user());
            });
        } catch (TenantAccessProvisioningException $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->back()->withInput()
                ->with('error', 'O acesso não foi atualizado: não foi possível atualizar o login no sistema vinculado. Erro: '.$e->getMessage());
        }

        return redirect()
            ->route('admin.companies.users.index', $company)
            ->with('success', 'Acesso atualizado.'.($provisioned['created'] ?? false ? $this->tenantInvitationMessage($provisioned) : ''));
    }

    public function destroy(Company $company, User $user): RedirectResponse
    {
        $workspace = $this->assertCompanyWorkspace($company, $user);

        if ($workspace->isCompanyAdmin() && $this->companyAdminCount($company) <= 1) {
            return redirect()
                ->route('admin.companies.users.index', $company)
                ->with('error', 'Não é possível remover o único administrador da empresa.');
        }

        DB::transaction(function () use ($company, $user, $workspace): void {
            // Antes de apagar: o login no inquilino vinculado é desativado (os dados de lá ficam).
            $this->tenantAccess->deactivate($user, $company, request()->user());

            $workspace->permissions()->delete();
            $workspace->delete();

            if ($user->workspaces()->doesntExist()) {
                $user->delete();
            } else {
                $this->workspaceManager->syncLegacyUserColumns($user);
            }
        });

        return redirect()
            ->route('admin.companies.users.index', $company)
            ->with('success', 'Acesso removido.');
    }

    public function resendInvitation(Company $company, User $user): RedirectResponse
    {
        $this->assertCompanyWorkspace($company, $user);
        $back = redirect()->back(fallback: route('admin.companies.users.index', $company));

        if (ResendUserInvitation::sentRecently($user)) {
            return $back->with('warning', "O e-mail para {$user->email} acabou de ser enviado. Aguarde 1 minuto para reenviar.");
        }

        try {
            $this->resendUserInvitation->execute($user, $company);
        } catch (\Throwable $e) {
            report($e);

            return $back->with('warning', "Não foi possível enviar o e-mail para {$user->email}. Tente novamente em instantes.");
        }

        $message = $user->hasCompletedRegistration()
            ? 'Enviamos o link para redefinir a senha para '.$user->email.'.'
            : 'Convite reenviado. Enviamos o e-mail para definir a senha para '.$user->email.'.';

        return $back->with('success', $message);
    }

    /**
     * Envia o convite do inquilino vinculado (marca e link dele) para o login recém-criado.
     *
     * @param  array{tenant: Tenant, user: User, created: bool, owner: bool}|null  $provisioned
     */
    private function tenantInvitationMessage(?array $provisioned): string
    {
        if ($provisioned === null || ! $provisioned['created']) {
            return '';
        }

        $name = $provisioned['tenant']->name();
        $profile = $provisioned['owner'] ? 'Owner' : 'membro da equipe, sem permissões';

        try {
            $this->tenantAccess->sendInvitation($provisioned);

            return " Login no sistema {$name} criado ({$profile}); convite enviado para definir a senha.";
        } catch (\Throwable $e) {
            report($e);

            return " Login no sistema {$name} criado ({$profile}), mas não foi possível enviar o convite. Use \"Reenviar convite {$name}\".";
        }
    }

    private function companyUsersQuery(Company $company)
    {
        return User::query()
            ->whereHas('workspaces', function ($q) use ($company) {
                $q->where('workspace_type', WorkspaceType::Company)
                    ->where('company_id', $company->id);
            })
            ->with(['workspaces' => function ($q) use ($company) {
                $q->where('workspace_type', WorkspaceType::Company)
                    ->where('company_id', $company->id);
            }])
            ->orderBy('name');
    }

    private function assertCompanyWorkspace(Company $company, User $user): UserWorkspace
    {
        $workspace = $this->workspaceManager->companyWorkspaceFor($user, $company->id);
        abort_unless($workspace, 404);

        return $workspace;
    }

    /**
     * @return array<string, mixed>
     */
    private function sharedFormProps(Company $company): array
    {
        $modules = [];
        foreach (PermissionModule::all() as $m) {
            if ($company->hasModuleEnabled($m)) {
                $modules[] = ['value' => $m->value, 'label' => $m->label()];
            }
        }

        $actions = array_map(fn (PermissionAction $a) => $a->toMatrixOption(), PermissionAction::forCompanyMatrix());

        return [
            'permissionModules' => $modules,
            'permissionActions' => $actions,
            'roleOptions' => [
                ['value' => UserRole::CompanyAdmin->value, 'label' => UserRole::CompanyAdmin->label()],
                ['value' => UserRole::CompanyUser->value, 'label' => UserRole::CompanyUser->label()],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedUserPayload(Request $request, ?User $existing, Company $company): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($existing, $company): void {
                    $owner = User::query()->where('email', $value)->first();

                    if (! $owner) {
                        return;
                    }

                    if ($existing && $owner->id === $existing->id) {
                        return;
                    }

                    if ($this->workspaceManager->companyWorkspaceFor($owner, $company->id)) {
                        $fail('Este e-mail já está vinculado a esta empresa.');
                    }
                },
            ],
            'role' => ['required', Rule::in([UserRole::CompanyAdmin->value, UserRole::CompanyUser->value])],
            'is_active' => ['boolean'],
            'permissions' => ['nullable', 'array'],
            'permissions.*.module' => ['required', Rule::enum(PermissionModule::class)],
            'permissions.*.action' => ['required', Rule::enum(PermissionAction::class)],
        ]);
    }

    private function companyAdminCount(Company $company): int
    {
        return UserWorkspace::query()
            ->where('workspace_type', WorkspaceType::Company)
            ->where('company_id', $company->id)
            ->where('role', UserRole::CompanyAdmin)
            ->count();
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function assertKeepsAtLeastOneActiveAdmin(Company $company, UserWorkspace $workspace, array $validated): void
    {
        if (! $workspace->isCompanyAdmin()) {
            return;
        }

        $newRole = UserRole::from($validated['role']);
        $newActive = (bool) ($validated['is_active'] ?? $workspace->is_active);

        if ($newRole === UserRole::CompanyAdmin && $newActive) {
            return;
        }

        $others = UserWorkspace::query()
            ->where('workspace_type', WorkspaceType::Company)
            ->where('company_id', $company->id)
            ->where('id', '!=', $workspace->id)
            ->where('role', UserRole::CompanyAdmin)
            ->where('is_active', true)
            ->count();

        if ($others < 1) {
            throw ValidationException::withMessages([
                'role' => 'Deve existir pelo menos um administrador da empresa ativo.',
            ]);
        }
    }
}
