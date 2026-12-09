<?php

namespace App\Tenancy;

use App\Actions\ResendUserInvitation;
use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Mail\UserInvitationMail;
use App\Models\Company;
use App\Models\TenantAccessAuditLog;
use App\Models\User;
use App\Models\UserWorkspace;
use App\Support\InvitationPassword;
use App\Support\WorkspaceManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Acesso da empresa cliente vinculada a um inquilino vira login nesse inquilino (PRD 2.7): a PASSEG é cliente da
 * Talents e cada Acesso cadastrado na empresa PASSEG em /admin (Clientes › PASSEG › Acessos) tem um usuário
 * correspondente no inquilino passeg, com o mesmo nome e e-mail.
 *
 * ÚNICO ponto do código autorizado a escrever de um inquilino no outro (o teste de isolamento confere). Regras:
 * - a empresa vinculada é achada pelo CNPJ em config/tenants.php (`client_company_cnpj`), nunca pelo nome;
 * - o usuário do inquilino guarda `provisioned_from_user_id` (o usuário da Talents); usuário criado direto no
 *   inquilino (sem esse vínculo) nunca é alterado, e um e-mail já usado por ele recusa o provisionamento;
 * - senhas separadas: o usuário do inquilino nasce com senha aleatória e recebe convite com a marca e o link do
 *   inquilino; hash de senha nunca é copiado;
 * - perfil: Owner se o inquilino ainda não tem Owner ativo; senão, membro da equipe sem permissões (o Owner do
 *   inquilino concede na Equipe);
 * - desativar ou excluir o Acesso desativa o login (conta e vínculo), sem apagar dados; reativar reativa; editar
 *   nome ou e-mail atualiza;
 * - cada ação grava {@see TenantAccessAuditLog} no lado de quem agiu.
 *
 * Tela Clientes › PASSEG › Acessos: {@see states()} (coluna «PASSEG»), {@see plan()} e {@see syncAll()} (botão
 * «Sincronizar», idempotente: só quem ainda não tem login), {@see setOwner()} (um Owner por vez, troca auditada) e
 * {@see resendInvitation()}.
 *
 * Os métodos rodam dentro da transação de quem chama (o Acesso e o login nascem ou caem juntos); o convite é
 * enviado à parte, depois da transação ({@see sendInvitation()}).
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

    /** O login do Acesso no inquilino tem convite pendente (enviado e ainda sem senha definida)? */
    public function hasPendingInvitation(User $source, Company $company): bool
    {
        $tenant = $this->linkedTenantFor($company);
        if ($tenant === null) {
            return false;
        }

        return (bool) $this->tenants->run($tenant, function () use ($source) {
            $user = $this->linkedUser($source);

            return $user !== null && ! $user->hasCompletedRegistration() && $user->invitation_sent_at !== null;
        });
    }

    /**
     * Cria (ou religa) o login no inquilino para o Acesso de $source na empresa vinculada. Devolve o usuário do
     * inquilino e se ele precisa de convite, ou null quando a empresa não é vinculada.
     *
     * @return array{tenant: Tenant, user: User, created: bool, owner: bool}|null
     *
     * @throws TenantAccessProvisioningException
     */
    public function provision(User $source, Company $company, bool $active, ?User $actor): ?array
    {
        $tenant = $this->linkedTenantFor($company);
        if ($tenant === null) {
            return null;
        }

        $result = $this->tenants->run($tenant, function () use ($source, $active) {
            $existing = $this->linkedUser($source);
            if ($existing !== null) {
                $this->applyIdentity($existing, $source);
                $this->applyActive($existing, $active);

                return ['user' => $existing, 'created' => false, 'owner' => (bool) $this->workspaces->talentsWorkspaceFor($existing)?->is_owner];
            }

            $this->assertEmailFree($source->email, null);
            $owner = ! $this->hasActiveOwner();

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

            return ['user' => $user, 'created' => true, 'owner' => $owner];
        });

        $this->audit($tenant, $result['created'] ? TenantAccessAuditLog::ACTION_PROVISIONED : TenantAccessAuditLog::ACTION_UPDATED, $company, $source, $result['user'], $actor, [
            'owner' => $result['owner'],
            'active' => $active,
        ]);

        return ['tenant' => $tenant] + $result;
    }

    /**
     * Acesso editado (nome, e-mail, ativo): leva ao login do inquilino. Sem login ainda (Acesso anterior à
     * funcionalidade), cria.
     *
     * @return array{tenant: Tenant, user: User, created: bool, owner: bool}|null
     *
     * @throws TenantAccessProvisioningException
     */
    public function sync(User $source, Company $company, bool $active, ?User $actor): ?array
    {
        $tenant = $this->linkedTenantFor($company);
        if ($tenant === null) {
            return null;
        }

        $state = $this->tenants->run($tenant, function () use ($source, $active) {
            $user = $this->linkedUser($source);
            if ($user === null) {
                return null;
            }
            $before = ['name' => $user->name, 'email' => $user->email, 'active' => $user->is_active];
            $this->applyIdentity($user, $source);
            $this->applyActive($user, $active);

            return ['user' => $user, 'before' => $before];
        });

        if ($state === null) {
            return $this->provision($source, $company, $active, $actor);
        }

        $user = $state['user'];
        $action = match (true) {
            $state['before']['active'] && ! $active => TenantAccessAuditLog::ACTION_DEACTIVATED,
            ! $state['before']['active'] && $active => TenantAccessAuditLog::ACTION_REACTIVATED,
            default => TenantAccessAuditLog::ACTION_UPDATED,
        };
        $this->audit($tenant, $action, $company, $source, $user, $actor, [
            'before' => $state['before'],
            'after' => ['name' => $user->name, 'email' => $user->email, 'active' => $active],
        ]);

        return ['tenant' => $tenant, 'user' => $user, 'created' => false, 'owner' => false];
    }

    /** Acesso excluído na Talents: o login do inquilino é desativado (os dados ficam). */
    public function deactivate(User $source, Company $company, ?User $actor): void
    {
        $tenant = $this->linkedTenantFor($company);
        if ($tenant === null) {
            return;
        }

        $user = $this->tenants->run($tenant, function () use ($source) {
            $user = $this->linkedUser($source);
            if ($user !== null) {
                $this->applyActive($user, false);
            }

            return $user;
        });

        if ($user !== null) {
            $this->audit($tenant, TenantAccessAuditLog::ACTION_DEACTIVATED, $company, $source, $user, $actor, ['reason' => 'acesso_removido']);
        }
    }

    /**
     * Convite do inquilino (marca e link dele) para definir a senha. Chamar depois da transação.
     *
     * @param  array{tenant: Tenant, user: User}  $provisioned
     */
    public function sendInvitation(array $provisioned): void
    {
        $this->tenants->run($provisioned['tenant'], function () use ($provisioned): void {
            $user = User::query()->findOrFail($provisioned['user']->id);
            $token = InvitationPassword::createToken($user);
            Mail::to($user->email)->send(new UserInvitationMail($user, null, InvitationPassword::setPasswordUrl($user, $token)));
            $user->forceFill(['invitation_sent_at' => now()])->save();
        });
    }

    /**
     * Acessos ativos da empresa que ainda não têm login no inquilino, na ordem em que foram criados.
     *
     * @return Collection<int, User>
     */
    public function unsyncedSources(Company $company): Collection
    {
        $tenant = $this->linkedTenantFor($company);
        if ($tenant === null) {
            return collect();
        }

        $active = User::query()->withActiveCompanyAccess($company->id)->orderBy('users.id')->get();
        $linked = $this->tenants->run($tenant, fn () => User::query()
            ->whereIn('provisioned_from_user_id', $active->pluck('id'))
            ->pluck('provisioned_from_user_id')
            ->flip());

        return $active->reject(fn (User $u) => $linked->has($u->id))->values();
    }

    /**
     * Estado de cada Acesso no inquilino: linked (login com senha definida), pending (login criado, convite não
     * usado) ou unsynced (sem login). `owner` é o Acesso cujo login é o Owner do inquilino (null se o Owner foi
     * criado direto lá).
     *
     * @param  Collection<int, User>  $sources
     * @return array{states: array<int, string>, owner: int|null}
     */
    public function states(Company $company, Collection $sources): array
    {
        $tenant = $this->linkedTenantFor($company);
        if ($tenant === null) {
            return ['states' => [], 'owner' => null];
        }

        return $this->tenants->run($tenant, function () use ($sources) {
            $linked = User::query()->whereIn('provisioned_from_user_id', $sources->pluck('id'))->get()->keyBy('provisioned_from_user_id');
            $ownerSource = null;
            foreach ($linked as $sourceId => $user) {
                if ($user->is_active && $this->workspaces->talentsWorkspaceFor($user)?->is_owner) {
                    $ownerSource = (int) $sourceId;
                }
            }

            $states = [];
            foreach ($sources as $source) {
                $user = $linked->get($source->id);
                $states[$source->id] = $user === null ? 'unsynced' : ($user->hasCompletedRegistration() ? 'linked' : 'pending');
            }

            return ['states' => $states, 'owner' => $ownerSource];
        });
    }

    /**
     * O que «Sincronizar» vai fazer, sem gravar nada: um item por Acesso ativo ainda sem login.
     *
     * @return list<array{id: int, name: string, email: string, action: string, owner: bool, message: string|null}>
     */
    public function plan(Company $company): array
    {
        $tenant = $this->linkedTenantFor($company);
        $sources = $this->unsyncedSources($company);
        if ($tenant === null || $sources->isEmpty()) {
            return [];
        }

        return $this->tenants->run($tenant, function () use ($sources) {
            $ownerTaken = $this->hasActiveOwner();
            $plan = [];
            foreach ($sources as $source) {
                $conflict = User::query()->whereRaw('lower(email) = ?', [Str::lower($source->email)])->exists();
                $owner = ! $conflict && ! $ownerTaken;
                $ownerTaken = $ownerTaken || $owner;
                $plan[] = [
                    'id' => $source->id,
                    'name' => $source->name,
                    'email' => $source->email,
                    'action' => $conflict ? 'conflict' : 'create',
                    'owner' => $owner,
                    'message' => $conflict ? 'já existe uma conta com este e-mail criada direto no sistema; não será alterada' : null,
                ];
            }

            return $plan;
        });
    }

    /**
     * Provisiona os Acessos ativos ainda sem login (idempotente: quem já tem login não é tocado). Cada pessoa em
     * sua transação; e-mail já usado por conta criada direto no inquilino fica de fora e é relatado. Os convites
     * saem à parte ({@see sendInvitation()}).
     *
     * @return array{created: list<array{tenant: Tenant, user: User, created: bool, owner: bool}>, conflicts: list<array{email: string, message: string}>}
     */
    public function syncAll(Company $company, ?User $actor): array
    {
        $report = ['created' => [], 'conflicts' => []];

        foreach ($this->unsyncedSources($company) as $source) {
            try {
                $provisioned = DB::transaction(fn () => $this->provision($source, $company, true, $actor));
            } catch (TenantAccessProvisioningException $e) {
                $report['conflicts'][] = ['email' => $source->email, 'message' => $e->getMessage()];

                continue;
            }
            if ($provisioned !== null && $provisioned['created']) {
                $report['created'][] = $provisioned;
            }
        }

        return $report;
    }

    /**
     * Define o login deste Acesso como o Owner do inquilino (um por vez; o anterior vira membro, sem
     * permissões até o novo Owner conceder). O Acesso precisa estar sincronizado e ativo.
     *
     * @throws TenantAccessProvisioningException
     */
    public function setOwner(User $source, Company $company, ?User $actor): void
    {
        $tenant = $this->linkedTenantFor($company);
        if ($tenant === null) {
            throw new TenantAccessProvisioningException('Esta empresa não está vinculada a um sistema.');
        }

        $result = $this->tenants->run($tenant, function () use ($source) {
            $user = $this->linkedUser($source);
            if ($user === null) {
                throw new TenantAccessProvisioningException('Sincronize este acesso com o sistema '.TenantBrand::name().' antes de defini-lo como Owner.');
            }
            $workspace = $this->workspaces->talentsWorkspaceFor($user);
            if (! $user->is_active || ! $workspace?->is_active) {
                throw new TenantAccessProvisioningException('O acesso precisa estar ativo para ser Owner do sistema '.TenantBrand::name().'.');
            }
            if ($workspace->is_owner) {
                return null;
            }

            return DB::transaction(function () use ($user, $workspace) {
                $previous = UserWorkspace::query()
                    ->where('workspace_type', WorkspaceType::Talents)
                    ->where('is_owner', true)
                    ->with('user')
                    ->get();

                foreach ($previous as $old) {
                    $old->update(['is_owner' => false]);
                    if ($old->user) {
                        $this->workspaces->syncLegacyUserColumns($old->user, $old);
                    }
                }
                $workspace->update(['is_owner' => true]);
                $this->workspaces->syncLegacyUserColumns($user, $workspace);

                return ['user' => $user, 'previous' => $previous->pluck('user.email')->filter()->values()->all()];
            });
        });

        if ($result === null) {
            return;
        }

        $this->audit($tenant, TenantAccessAuditLog::ACTION_OWNER_CHANGED, $company, $source, $result['user'], $actor, [
            'previous_owners' => $result['previous'],
        ]);
    }

    /**
     * Reenvia o convite do inquilino (marca e link dele) ao login deste Acesso.
     *
     * @throws TenantAccessProvisioningException
     */
    public function resendInvitation(User $source, Company $company, ?User $actor): void
    {
        $tenant = $this->linkedTenantFor($company);
        $user = $tenant === null ? null : $this->tenants->run($tenant, fn () => $this->linkedUser($source));
        if ($tenant === null || $user === null) {
            throw new TenantAccessProvisioningException('Sincronize este acesso com o sistema antes de reenviar o convite.');
        }
        if (ResendUserInvitation::sentRecently($user)) {
            throw new TenantAccessProvisioningException('O convite do sistema '.$tenant->name().' para '.$user->email.' acabou de ser enviado. Aguarde 1 minuto para reenviar.');
        }

        $this->sendInvitation(['tenant' => $tenant, 'user' => $user]);
        $this->audit($tenant, TenantAccessAuditLog::ACTION_INVITATION_RESENT, $company, $source, $user, $actor, []);
    }

    /** Usuário do inquilino corrente criado pelo Acesso de $source. */
    private function linkedUser(User $source): ?User
    {
        return User::query()->where('provisioned_from_user_id', $source->id)->first();
    }

    private function applyIdentity(User $user, User $source): void
    {
        if ($user->email !== $source->email) {
            $this->assertEmailFree($source->email, $user->id);
        }
        $user->update(['name' => $source->name, 'email' => $source->email]);
    }

    private function applyActive(User $user, bool $active): void
    {
        $user->forceFill(['is_active' => $active])->save();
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
                'Já existe uma conta com o e-mail %s no sistema %s, criada lá. O Acesso não foi salvo: use outro e-mail ou peça ao Owner do %s para remover essa conta.',
                $email,
                TenantBrand::name(),
                TenantBrand::name(),
            ));
        }
    }

    private function hasActiveOwner(): bool
    {
        return UserWorkspace::query()
            ->where('workspace_type', WorkspaceType::Talents)
            ->where('is_owner', true)
            ->where('is_active', true)
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->exists();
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

    private static function digits(string $value): string
    {
        return (string) preg_replace('/\D/', '', $value);
    }
}
