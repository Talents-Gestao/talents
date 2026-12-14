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
use App\Support\EmailAddress;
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
                    'is_owner' => $workspace?->isOwner() ?? false,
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
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatedPayload($request, null);

        $existingUser = EmailAddress::users($validated['email'])->orderBy('id')->first();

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
                isOwner: false,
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
                'is_owner' => false,
            ]);

            $workspace = $this->workspaceManager->createTalentsWorkspace(
                $user,
                isOwner: false,
                isActive: $validated['is_active'] ?? true,
            );

            $mailMessage = 'Usuário criado.';
        }

        $this->syncAdminUserPermissions->execute(
            $workspace,
            $validated['permissions'] ?? SyncAdminUserPermissions::defaultNewCollaboratorGrants(),
        );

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

        $permissions = $workspace->isOwner()
            ? []
            : $workspace->adminPermissions->map(fn ($p) => [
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
                'is_owner' => $workspace->isOwner(),
                'is_active' => (bool) $workspace->is_active,
                'is_commercial' => (bool) $user->is_commercial,
                'commission_percent' => (float) ($user->commission_percent ?? 0),
                'permissions' => $permissions,
            ],
            // Reset da verificação em duas etapas: só o proprietário Talents, e não sobre si mesmo.
            'mfa' => [
                'active' => app(MfaService::class)->isActive($user),
                'can_reset' => (bool) (auth()->user()?->isOwner() && auth()->id() !== $user->id),
            ],
            'permissionModules' => $this->permissionModulesPayload(),
            'permissionActions' => $this->permissionActionsPayload(),
            'defaultPermissions' => SyncAdminUserPermissions::defaultNewCollaboratorGrants(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $workspace = $this->assertTalentsWorkspace($user);
        $user->setActiveWorkspace($workspace);

        $validated = $this->validatedPayload($request, $user);

        if ($workspace->isOwner()) {
            if (($validated['is_active'] ?? $workspace->is_active) === false) {
                throw ValidationException::withMessages([
                    'is_active' => 'A conta do proprietário não pode ser desativada.',
                ]);
            }

            $user->update([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'is_active' => true,
                'is_commercial' => $validated['is_commercial'] ?? $user->is_commercial,
                'commission_percent' => $validated['commission_percent'] ?? $user->commission_percent,
            ]);

            $workspace->update(['is_active' => true]);
            $this->syncAdminUserPermissions->execute($workspace, []);
        } else {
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

            $this->syncAdminUserPermissions->execute(
                $workspace,
                $validated['permissions'] ?? [],
            );
        }

        $this->workspaceManager->syncLegacyUserColumns($user);

        return redirect()->route('admin.users.index')->with('success', 'Usuário atualizado.');
    }

    public function destroy(User $user): RedirectResponse
    {
        $workspace = $this->assertTalentsWorkspace($user);

        if ($workspace->isOwner()) {
            return redirect()->route('admin.users.index')->with('error', 'Não é possível remover o proprietário da plataforma.');
        }

        if ($user->id === auth()->id()) {
            return redirect()->route('admin.users.index')->with('error', 'Não pode remover a sua própria conta.');
        }

        if (! $this->otherActiveSuperAdminsExist($workspace)) {
            return redirect()->route('admin.users.index')->with('error', 'Tem de existir pelo menos um super administrador ativo.');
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

        // Gravado e procurado na forma única (sem espaços, minúsculas), como nos Acessos da empresa.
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
                function (string $attribute, mixed $value, \Closure $fail) use ($existing): void {
                    foreach (EmailAddress::users($value)->get() as $owner) {
                        if ($existing && $owner->id === $existing->id) {
                            continue;
                        }

                        if ($this->workspaceManager->talentsWorkspaceFor($owner)) {
                            $fail('Este e-mail já pertence à equipe Talents.');

                            return;
                        }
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
                'included' => $m->includedInTeamProfile(),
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
            'is_active' => 'Tem de existir pelo menos um super administrador ativo.',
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
