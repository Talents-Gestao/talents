<?php

namespace App\Tenancy;

use App\Enums\UserRole;
use App\Mail\UserInvitationMail;
use App\Models\Company;
use App\Models\TenantAccessAuditLog;
use App\Models\User;
use App\Support\InvitationPassword;
use App\Support\WorkspaceManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Acesso da empresa cliente vinculada a um inquilino vira login nesse inquilino (PRD 2.7), de forma invisível: a
 * PASSEG é cliente da Talents e cada Acesso cadastrado na empresa PASSEG em /admin (Clientes › PASSEG › Acessos)
 * tem um usuário correspondente no inquilino passeg, com o mesmo nome e e-mail. A tela não mostra nada disso.
 *
 * ÚNICO ponto do código autorizado a escrever de um inquilino no outro (o teste de isolamento confere). Regras:
 * - a empresa vinculada é achada pelo CNPJ em config/tenants.php (`client_company_cnpj`), nunca pelo nome;
 * - o usuário do inquilino guarda `provisioned_from_user_id` (o usuário da Talents); usuário criado direto no
 *   inquilino (sem esse vínculo) nunca é alterado, e um e-mail já usado por ele impede o provisionamento (falha
 *   registrada no log e na auditoria; o Acesso da Talents continua salvo);
 * - senhas separadas: o usuário do inquilino nasce com senha aleatória e recebe convite com a marca e o link do
 *   inquilino (assunto «Convite — equipe administrativa {marca}»); hash de senha nunca é copiado;
 * - perfil pelo papel do Acesso: Administrador da empresa = Owner do inquilino (pode haver vários); Usuário da
 *   empresa = membro da equipe sem permissões;
 * - Acesso desativado ou excluído desativa o login (conta e vínculo), sem apagar dados; reativar reativa; editar
 *   nome, e-mail ou papel atualiza;
 * - {@see reconcile()} é idempotente: chamado ao salvar o Acesso e pela rotina `tenants:provision-accesses` (a
 *   cada 10 min), que também cria os logins que faltam e reenvia o convite que nunca saiu (nunca para quem já
 *   tem convite pendente ou senha definida);
 * - nunca lança para quem chama: falha vai para o log e para {@see TenantAccessAuditLog} (`failed`, sem repetir a
 *   mesma falha seguida); cada mudança grava a auditoria no lado da Talents.
 */
class TenantAccessProvisioner
{
    public function __construct(
        private readonly TenantManager $tenants,
        private readonly WorkspaceManager $workspaces,
    ) {}

    /** Inquilino vinculado à empresa (cliente da Talents), ou null. Só no inquilino padrão. */
    public function linkedTenantFor(Company $company): ?Tenant
    {
        if (! $this->tenants->current()->isDefault) {
            return null;
        }

        $cnpj = self::digits((string) $company->cnpj);
        if ($cnpj === '') {
            return null;
        }

        foreach ($this->tenants->others() as $tenant) {
            $configured = self::digits((string) config("tenants.tenants.{$tenant->key}.client_company_cnpj"));
            if ($configured !== '' && $configured === $cnpj) {
                return $tenant;
            }
        }

        return null;
    }

    /**
     * Leva o estado do Acesso de $source na empresa vinculada ao login do inquilino: cria se falta, atualiza nome,
     * e-mail, ativo e Owner, e envia o convite se ele nunca saiu. Sem Acesso na empresa, desativa o login.
     *
     * @return 'provisioned'|'updated'|'unchanged'|'deactivated'|'failed'|null null quando a empresa não é vinculada
     */
    public function reconcile(User $source, Company $company, ?User $actor = null): ?string
    {
        $tenant = $this->linkedTenantFor($company);
        if ($tenant === null) {
            return null;
        }

        $workspace = $this->workspaces->companyWorkspaceFor($source, $company->id);
        if ($workspace === null) {
            $this->deactivate($source, $company, $actor);

            return 'deactivated';
        }

        $active = (bool) $source->is_active && (bool) $workspace->is_active;
        $owner = $workspace->role === UserRole::CompanyAdmin;

        try {
            $result = $this->tenants->run($tenant, fn () => DB::transaction(fn () => $this->applyState($source, $active, $owner)));
        } catch (\Throwable $e) {
            $this->fail($tenant, $company, $source, $actor, $e);

            return 'failed';
        }

        $action = $this->auditChange($tenant, $company, $source, $result, $actor, $active, $owner);

        if ($active && $result['needs_invitation']) {
            try {
                $this->sendInvitation($tenant, $result['user']);
            } catch (\Throwable $e) {
                $this->fail($tenant, $company, $source, $actor, $e, 'invitation');

                return 'failed';
            }
        }

        return $action;
    }

    /**
     * Acesso excluído na Talents (ou sem vínculo com a empresa): o login do inquilino é desativado (os dados ficam).
     * Nunca lança.
     */
    public function deactivate(User $source, Company $company, ?User $actor = null): void
    {
        $tenant = $this->linkedTenantFor($company);
        if ($tenant === null) {
            return;
        }

        try {
            $user = $this->deactivateLinkedUser($tenant, $source);
        } catch (\Throwable $e) {
            $this->fail($tenant, $company, $source, $actor, $e);

            return;
        }

        if ($user !== null) {
            $this->audit($tenant, TenantAccessAuditLog::ACTION_DEACTIVATED, $company, $source, $user, $actor, ['reason' => 'acesso_removido']);
        }
    }

    /**
     * Empresa excluída na Talents: desativa o login do inquilino como {@see deactivate()}, mas a falha sobe, para a
     * exclusão (na mesma transação) ser desfeita inteira em vez de deixar logins ativos de uma empresa que sumiu.
     */
    public function deactivateForDeletedCompany(User $source, Company $company, ?User $actor = null): void
    {
        $tenant = $this->linkedTenantFor($company);
        if ($tenant === null) {
            return;
        }

        $user = $this->deactivateLinkedUser($tenant, $source);

        if ($user !== null) {
            $this->audit($tenant, TenantAccessAuditLog::ACTION_DEACTIVATED, $company, $source, $user, $actor, ['reason' => 'empresa_excluida']);
        }
    }

    /** Desativa no inquilino o login criado pelo Acesso de $source; devolve-o, ou null se não havia o que mudar. */
    private function deactivateLinkedUser(Tenant $tenant, User $source): ?User
    {
        return $this->tenants->run($tenant, function () use ($source) {
            $user = $this->linkedUser($source);
            if ($user === null || ! $user->is_active) {
                return null;
            }
            $this->applyActive($user, false);

            return $user;
        });
    }

    /**
     * Rotina (`tenants:provision-accesses`): reconcilia os Acessos ativos de todas as empresas vinculadas.
     *
     * @return array<string, int> contagem por resultado
     */
    public function reconcileAll(): array
    {
        $counts = [];
        $companies = Company::query()->whereNotNull('cnpj')->get()->filter(fn (Company $c) => $this->linkedTenantFor($c) !== null);

        foreach ($companies as $company) {
            foreach (User::query()->withActiveCompanyAccess($company->id)->orderBy('users.id')->get() as $source) {
                $result = $this->reconcile($source, $company);
                $counts[$result] = ($counts[$result] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * Dentro do inquilino: cria ou atualiza o login. Devolve o usuário, se foi criado, o estado anterior e se
     * precisa de convite (sem senha definida e nenhum convite saiu com sucesso).
     *
     * @return array{user: User, created: bool, before: array<string, mixed>|null, needs_invitation: bool}
     */
    private function applyState(User $source, bool $active, bool $owner): array
    {
        $user = $this->linkedUser($source);

        if ($user === null) {
            $this->assertEmailFree($source->email, null);
            $user = User::create([
                'name' => $source->name,
                'email' => $source->email,
                'password' => Hash::make(Str::password(40)),
                'role' => UserRole::SuperAdmin,
                'company_id' => null,
                'email_verified_at' => now(),
                'is_active' => $active,
            ]);
            $user->forceFill(['provisioned_from_user_id' => $source->id])->save();
            $workspace = $this->workspaces->createTalentsWorkspace($user, isOwner: $owner, isActive: $active);
            $this->workspaces->syncLegacyUserColumns($user, $workspace);

            return ['user' => $user, 'created' => true, 'before' => null, 'needs_invitation' => true];
        }

        $workspace = $this->workspaces->talentsWorkspaceFor($user);
        $before = ['name' => $user->name, 'email' => $user->email, 'active' => (bool) $user->is_active, 'owner' => (bool) $workspace?->is_owner];

        if ($user->email !== $source->email) {
            $this->assertEmailFree($source->email, $user->id);
        }
        $user->update(['name' => $source->name, 'email' => $source->email]);
        $this->applyActive($user, $active);
        if ($workspace !== null && (bool) $workspace->is_owner !== $owner) {
            $workspace->update(['is_owner' => $owner]);
            $this->workspaces->syncLegacyUserColumns($user, $workspace);
        }

        return [
            'user' => $user,
            'created' => false,
            'before' => $before,
            'needs_invitation' => ! $user->hasCompletedRegistration() && $user->invitation_sent_at === null,
        ];
    }

    /**
     * @param  array{user: User, created: bool, before: array<string, mixed>|null, needs_invitation: bool}  $result
     */
    private function auditChange(Tenant $tenant, Company $company, User $source, array $result, ?User $actor, bool $active, bool $owner): string
    {
        $user = $result['user'];
        if ($result['created']) {
            $this->audit($tenant, TenantAccessAuditLog::ACTION_PROVISIONED, $company, $source, $user, $actor, ['owner' => $owner, 'active' => $active]);

            return 'provisioned';
        }

        $before = $result['before'];
        $after = ['name' => $user->name, 'email' => $user->email, 'active' => $active, 'owner' => $owner];
        if ($before === $after) {
            return 'unchanged';
        }

        $action = match (true) {
            $before['active'] && ! $active => TenantAccessAuditLog::ACTION_DEACTIVATED,
            ! $before['active'] && $active => TenantAccessAuditLog::ACTION_REACTIVATED,
            default => TenantAccessAuditLog::ACTION_UPDATED,
        };
        $this->audit($tenant, $action, $company, $source, $user, $actor, ['before' => $before, 'after' => $after]);

        return 'updated';
    }

    /** Convite do inquilino (marca e link dele) para definir a senha; marca o envio quando o servidor aceita. */
    private function sendInvitation(Tenant $tenant, User $user): void
    {
        $this->tenants->run($tenant, function () use ($user): void {
            $user = User::query()->findOrFail($user->id);
            $token = InvitationPassword::createToken($user);
            Mail::to($user->email)->send(new UserInvitationMail($user, null, InvitationPassword::setPasswordUrl($user, $token)));
            $user->forceFill(['invitation_sent_at' => now()])->save();
        });
    }

    /** Falha: log + auditoria `failed`, sem repetir a mesma falha seguida (a rotina tenta a cada 10 min). */
    private function fail(Tenant $tenant, Company $company, User $source, ?User $actor, \Throwable $e, string $step = 'provision'): void
    {
        report($e);

        $details = ['step' => $step, 'message' => Str::limit($e->getMessage(), 500)];
        $last = TenantAccessAuditLog::query()
            ->where('target_tenant', $tenant->key)
            ->where('source_user_id', $source->id)
            ->latest('id')
            ->first();
        if ($last !== null && $last->action === TenantAccessAuditLog::ACTION_FAILED && $last->details === $details) {
            return;
        }

        TenantAccessAuditLog::query()->create([
            'target_tenant' => $tenant->key,
            'action' => TenantAccessAuditLog::ACTION_FAILED,
            'company_id' => $company->id,
            'source_user_id' => $source->id,
            'target_user_id' => null,
            'actor_user_id' => $actor?->id,
            'details' => $details,
        ]);
    }

    /** Usuário do inquilino corrente criado pelo Acesso de $source. */
    private function linkedUser(User $source): ?User
    {
        return User::query()->where('provisioned_from_user_id', $source->id)->first();
    }

    private function applyActive(User $user, bool $active): void
    {
        if ((bool) $user->is_active !== $active) {
            $user->forceFill(['is_active' => $active])->save();
        }
        $this->workspaces->talentsWorkspaceFor($user)?->update(['is_active' => $active]);
    }

    /** E-mail livre no inquilino corrente (uma conta criada direto lá nunca é tomada nem alterada). */
    private function assertEmailFree(string $email, ?int $ignoreId): void
    {
        $taken = User::query()
            ->whereRaw('lower(email) = ?', [Str::lower($email)])
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($taken) {
            throw new TenantAccessProvisioningException(sprintf(
                'Já existe uma conta com o e-mail %s no sistema %s, criada lá; ela não é alterada.',
                $email,
                TenantBrand::name(),
            ));
        }
    }

    /** @param  array<string, mixed>  $details */
    private function audit(Tenant $tenant, string $action, Company $company, User $source, User $target, ?User $actor, array $details): void
    {
        TenantAccessAuditLog::query()->create([
            'target_tenant' => $tenant->key,
            'action' => $action,
            'company_id' => $company->id,
            'source_user_id' => $source->id,
            'target_user_id' => $target->id,
            'actor_user_id' => $actor?->id,
            'details' => $details,
        ]);
    }

    /** CNPJ só com os dígitos (a comparação ignora pontos, barra e traço). */
    private static function digits(string $value): string
    {
        return (string) preg_replace('/\D/', '', $value);
    }
}
