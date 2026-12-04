<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ResendUserInvitation;
use App\Actions\SyncAdminUserPermissions;
use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Http\Controllers\Controller;
use App\Mail\UserInvitationMail;
use App\Models\User;
use App\Models\UserWorkspace;
use App\Services\Mfa\MfaService;
use App\Support\InvitationPassword;
use App\Support\WorkspaceManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminUserController extends Controller
{
    public function __construct(
        private ResendUserInvitation $resendUserInvitation,
        private WorkspaceManager $workspaceManager,
        private SyncAdminUserPermissions $syncAdminUserPermissions,
    ) {}

    public function index(): Response
    {
        $users = User::query()
            ->whereHas('workspaces', fn ($q) => $q->where('workspace_type', WorkspaceType::Talents))
            ->with(['workspaces' => fn ($q) => $q->where('workspace_type', WorkspaceType::Talents)])
            ->orderBy('name')
            ->get()
            ->map(function (User $u) {
                $workspace = $u->workspaces->first();
                $u->setActiveWorkspace($workspace);

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'is_active' => $workspace ? (bool) $workspace->is_active : $u->isActive(),
                    'is_commercial' => (bool) $u->is_commercial,
                    'commission_percent' => (float) ($u->commission_percent ?? 0),
                    'pending_registration' => ! $u->hasCompletedRegistration(),
                ];
            });

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Users/Form', [
            'mode' => 'create',
            'user' => null,
            'permissionModules' => $this->permissionModulesPayload(),
            'permissionActions' => $this->permissionActionsPayload(),
            'defaultPermissions' => SyncAdminUserPermissions::defaultNewCollaboratorGrants(),
            // Quem entra pela Equipe é Admin Talents: acesso total, a matriz não aparece.
            'fullAccess' => true,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatedPayload($request, null);

        $existingUser = User::query()->where('email', $validated['email'])->first();

        if ($existingUser) {
            if ($this->workspaceManager->talentsWorkspaceFor($existingUser)) {
                throw ValidationException::withMessages([
                    'email' => 'Este e-mail já pertence à equipe Talents.',
                ]);
            }

            $existingUser->update([
                'name' => $validated['name'],
                'is_commercial' => $validated['is_commercial'] ?? $existingUser->is_commercial,
                'commission_percent' => $validated['commission_percent'] ?? $existingUser->commission_percent,
            ]);

            $workspace = $this->workspaceManager->createTalentsWorkspace(
                $existingUser,
                isActive: $validated['is_active'] ?? true,
            );

            $user = $existingUser;
            $mailMessage = 'Usuário vinculado à equipe Talents (conta existente reutilizada).';
        } else {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make(Str::password(32)),
                'role' => UserRole::SuperAdmin,
                'company_id' => null,
                'email_verified_at' => now(),
                'is_active' => $validated['is_active'] ?? true,
                'is_commercial' => $validated['is_commercial'] ?? false,
                'commission_percent' => $validated['commission_percent'] ?? 0,
            ]);

            $workspace = $this->workspaceManager->createTalentsWorkspace(
                $user,
                isActive: $validated['is_active'] ?? true,
            );

            $mailMessage = 'Usuário criado.';
        }

        // Admin Talents ignora a matriz: só grava linhas quando a tela as envia (perfis sem acesso total).
        if (array_key_exists('permissions', $validated)) {
            $this->syncAdminUserPermissions->execute($workspace, $validated['permissions'] ?? []);
        }

        if (! $user->hasCompletedRegistration()) {
            try {
                $token = InvitationPassword::createToken($user);
                $resetUrl = InvitationPassword::setPasswordUrl($user, $token);
                Mail::to($user->email)->send(new UserInvitationMail($user, null, $resetUrl));
                $mailMessage .= ' Foi enviado um e-mail com o link para definir a senha.';
            } catch (\Throwable $e) {
                report($e);
                $mailMessage .= ' O e-mail de convite não pôde ser enviado. Erro: '.$e->getMessage();
            }
        }

        $this->workspaceManager->syncLegacyUserColumns($user);

        return redirect()->route('admin.users.index')->with('success', $mailMessage);
    }

    public function edit(User $user): Response
    {
        $workspace = $this->assertTalentsWorkspace($user);
        $user->setActiveWorkspace($workspace);
        $workspace->load('adminPermissions');

        $permissions = $workspace->adminPermissions->map(fn ($p) => [
            'module' => $p->module instanceof AdminPermissionModule
                ? $p->module->value
                : (string) $p->module,
            'action' => $p->action instanceof PermissionAction
                ? $p->action->value
                : (string) $p->action,
        ])->values()->all();

        return Inertia::render('Admin/Users/Form', [
            'mode' => 'edit',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => (bool) $workspace->is_active,
                'is_commercial' => (bool) $user->is_commercial,
                'commission_percent' => (float) ($user->commission_percent ?? 0),
                'permissions' => $permissions,
            ],
            // Reset da verificação em duas etapas: qualquer Admin Talents, e não sobre si mesmo.
            'mfa' => [
                'active' => app(MfaService::class)->isActive($user),
                'can_reset' => (bool) (auth()->user()?->isTalentsAdmin() && auth()->id() !== $user->id),
            ],
            'permissionModules' => $this->permissionModulesPayload(),
            'permissionActions' => $this->permissionActionsPayload(),
            'defaultPermissions' => SyncAdminUserPermissions::defaultNewCollaboratorGrants(),
            'fullAccess' => true,
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $workspace = $this->assertTalentsWorkspace($user);
        $user->setActiveWorkspace($workspace);

        $validated = $this->validatedPayload($request, $user);

        if ($user->id === auth()->id() && ($validated['is_active'] ?? true) === false) {
            throw ValidationException::withMessages([
                'is_active' => 'Não pode desativar a sua própria conta.',
            ]);
        }

        $this->assertKeepsAtLeastOneActiveSuperAdmin($workspace, $validated);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'is_active' => $validated['is_active'] ?? $user->is_active,
            'is_commercial' => $validated['is_commercial'] ?? $user->is_commercial,
            'commission_percent' => $validated['commission_percent'] ?? $user->commission_percent,
        ]);

        $workspace->update([
            'is_active' => $validated['is_active'] ?? $workspace->is_active,
        ]);

        // Admin Talents ignora a matriz: as linhas já gravadas só mudam quando a tela as envia.
        if (array_key_exists('permissions', $validated)) {
            $this->syncAdminUserPermissions->execute($workspace, $validated['permissions'] ?? []);
        }

        $this->workspaceManager->syncLegacyUserColumns($user);

        return redirect()->route('admin.users.index')->with('success', 'Usuário atualizado.');
    }

    public function destroy(User $user): RedirectResponse
    {
        $workspace = $this->assertTalentsWorkspace($user);

        if ($user->id === auth()->id()) {
            return redirect()->route('admin.users.index')->with('error', 'Não pode remover a sua própria conta.');
        }

        if (! $this->otherActiveSuperAdminsExist($workspace)) {
            return redirect()->route('admin.users.index')->with('error', 'Tem de existir pelo menos um Admin Talents ativo.');
        }

        $workspace->delete();

        if ($user->workspaces()->doesntExist()) {
            $user->delete();
        } else {
            $this->workspaceManager->syncLegacyUserColumns($user);
        }

        return redirect()->route('admin.users.index')->with('success', 'Usuário removido.');
    }

    public function resendInvitation(User $user): RedirectResponse
    {
        $this->assertTalentsWorkspace($user);

        try {
            $this->resendUserInvitation->execute($user);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('admin.users.index')->with(
                'error',
                'Não foi possível reenviar o convite. Erro: '.$e->getMessage()
            );
        }

        $message = $user->hasCompletedRegistration()
            ? 'Link para redefinir a senha enviado para '.$user->email.'.'
            : 'Convite reenviado para '.$user->email.'.';

        return redirect()->route('admin.users.index')->with('success', $message);
    }

    private function assertTalentsWorkspace(User $user): UserWorkspace
    {
        $workspace = $this->workspaceManager->talentsWorkspaceFor($user);
        abort_unless($workspace, 404);

        return $workspace;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPayload(Request $request, ?User $existing): array
    {
        $moduleValues = array_map(
            static fn (AdminPermissionModule $m) => $m->value,
            AdminPermissionModule::all(),
        );
        $actionValues = array_map(
            static fn (PermissionAction $a) => $a->value,
            AdminPermissionModule::matrixActions(),
        );

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($existing): void {
                    $owner = User::query()->where('email', $value)->first();

                    if (! $owner) {
                        return;
                    }

                    if ($existing && $owner->id === $existing->id) {
                        return;
                    }

                    if ($this->workspaceManager->talentsWorkspaceFor($owner)) {
                        $fail('Este e-mail já pertence à equipe Talents.');
                    }
                },
            ],
            'is_active' => ['boolean'],
            'is_commercial' => ['boolean'],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'permissions' => ['nullable', 'array'],
            'permissions.*.module' => ['required_with:permissions', 'string', Rule::in($moduleValues)],
            'permissions.*.action' => ['required_with:permissions', 'string', Rule::in($actionValues)],
        ]);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function permissionModulesPayload(): array
    {
        return array_map(
            static fn (AdminPermissionModule $m) => [
                'value' => $m->value,
                'label' => $m->label(),
            ],
            AdminPermissionModule::all(),
        );
    }

    /**
     * «Validar» aparece só nos módulos que a usam (only_modules), como na matriz do portal.
     *
     * @return list<array{value: string, label: string, only_modules: list<string>|null}>
     */
    private function permissionActionsPayload(): array
    {
        return array_map(
            static function (PermissionAction $a): array {
                $modules = AdminPermissionModule::modulesForAction($a);

                return [
                    'value' => $a->value,
                    'label' => $a->label(),
                    'only_modules' => $modules === null ? null : array_map(static fn (AdminPermissionModule $m) => $m->value, $modules),
                ];
            },
            AdminPermissionModule::matrixActions(),
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function assertKeepsAtLeastOneActiveSuperAdmin(UserWorkspace $workspace, array $validated): void
    {
        $newActive = (bool) ($validated['is_active'] ?? $workspace->is_active);

        if ($newActive) {
            return;
        }

        if ($this->otherActiveSuperAdminsExist($workspace)) {
            return;
        }

        throw ValidationException::withMessages([
            'is_active' => 'Tem de existir pelo menos um Admin Talents ativo.',
        ]);
    }

    private function otherActiveSuperAdminsExist(UserWorkspace $excluding): bool
    {
        return UserWorkspace::query()
            ->where('workspace_type', WorkspaceType::Talents)
            ->where('id', '!=', $excluding->id)
            ->where('is_active', true)
            ->exists();
    }
}
