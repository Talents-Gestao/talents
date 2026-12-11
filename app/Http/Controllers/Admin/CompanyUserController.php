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
use App\Support\EmailAddress;
use App\Support\WorkspaceManager;
use App\Tenancy\TenantAccessProvisioner;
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

        return Inertia::render('Admin/Companies/Users/Index', [
            'company' => $company->only('id', 'name'),
            'users' => $users->map(function (User $u) use ($activeIds) {
                $workspace = $u->workspaces->first();

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $workspace?->role->value ?? $u->role->value,
                    'is_active' => $activeIds->has($u->id),
                    'pending_registration' => ! $u->hasCompletedRegistration(),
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
            'user' => null,
            ...$this->sharedFormProps($company),
        ]);
    }

    public function store(Request $request, Company $company): RedirectResponse
    {
        $validated = $this->validatedUserPayload($request, null, $company);
        $role = UserRole::from($validated['role']);
        $active = $validated['is_active'] ?? true;

        try {
            [$user, $mailMessage] = DB::transaction(function () use ($validated, $company, $role, $active) {
                $existingUser = EmailAddress::users($validated['email'])->orderBy('id')->first();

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

                return [$user, $mailMessage];
            });
        } catch (ValidationException $e) {
            throw $e;
        }

        // E-mail na hora (síncrono): o Acesso já está salvo; falha de envio não o desfaz, só vira alerta.
        $portal = $this->sendPortalInvitation($user, $company);
        // Empresa vinculada a um inquilino (PASSEG): login e convite de lá, invisíveis na tela (falha só no log e na
        // auditoria; a rotina tenants:provision-accesses tenta de novo).
        $this->tenantAccess->reconcile($user, $company, $request->user());
        [$level, $message] = $this->creationMessage($user->email, $portal, trim($mailMessage));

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
     * @return array{0: 'success'|'warning', 1: string}
     */
    private function creationMessage(string $email, string $portal, string $base): array
    {
        if ($portal === 'failed') {
            return ['warning', "Acesso criado, mas não foi possível enviar o e-mail para {$email}. Use \"Reenviar convite\" ou tente novamente em instantes."];
        }

        $message = match ($portal) {
            'sent' => "Acesso criado. Enviamos o e-mail para definir a senha para {$email}.",
            'pending' => "Acesso criado. {$email} já tem um convite pendente; não enviamos outro.",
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

        DB::transaction(function () use ($company, $user, $workspace, $validated) {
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
        });

        $this->tenantAccess->reconcile($user->fresh(), $company, $request->user());

        return redirect()
            ->route('admin.companies.users.index', $company)
            ->with('success', 'Acesso atualizado.');
    }

    public function destroy(Company $company, User $user): RedirectResponse
    {
        $workspace = $this->assertCompanyWorkspace($company, $user);

        if ($workspace->isCompanyAdmin() && $this->companyAdminCount($company) <= 1) {
            return redirect()
                ->route('admin.companies.users.index', $company)
                ->with('error', 'Não é possível remover o único administrador da empresa.');
        }

        DB::transaction(function () use ($user, $workspace): void {
            $workspace->permissions()->delete();
            $workspace->delete();

            if ($user->workspaces()->doesntExist()) {
                $user->delete();
            } else {
                $this->workspaceManager->syncLegacyUserColumns($user);
            }
        });

        // O login no inquilino vinculado é desativado (os dados de lá ficam).
        $this->tenantAccess->deactivate($user, $company, request()->user());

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
        // Gravado e procurado na forma única (sem espaços, minúsculas): «Ana@X.com» é a mesma conta de «ana@x.com».
        if ($request->has('email')) {
            $request->merge(['email' => EmailAddress::normalize($request->input('email'))]);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($existing, $company): void {
                    $owners = EmailAddress::users($value)->get();

                    foreach ($owners as $owner) {
                        if ($existing && $owner->id === $existing->id) {
                            continue;
                        }

                        if ($this->workspaceManager->companyWorkspaceFor($owner, $company->id)) {
                            $fail('Este e-mail já está vinculado a esta empresa.');

                            return;
                        }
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
