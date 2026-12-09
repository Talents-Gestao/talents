<?php

namespace Tests\Feature\Tenancy;

use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Enums\UserRole;
use App\Models\AdminUserPermission;
use App\Models\Company;
use App\Models\TenantAccessAuditLog;
use App\Models\User;
use App\Models\UserWorkspace;
use App\Support\WorkspaceManager;
use App\Tenancy\TenantAccessProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Clientes › PASSEG › Acessos: coluna «PASSEG», botão «Sincronizar» (idempotente), Owner único com troca auditada,
 * reenvio do convite, permissão de editar Clientes e isolamento entre inquilinos.
 */
class TenantAccessSyncTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private const CNPJ = '98.765.432/0001-10';

    /** @var list<string> */
    private array $mailedTo = [];

    private User $owner;

    private Company $passeg;

    protected function setUp(): void
    {
        parent::setUp();

        // Comparação só por dígitos: o CNPJ do config vem sem máscara e o da empresa com.
        config(['tenants.tenants.passeg.client_company_cnpj' => '98765432000110']);
        Event::listen(MessageSending::class, function (MessageSending $event): void {
            $this->mailedTo[] = $event->message->getTo()[0]->getAddress();
        });

        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
        $this->passeg = Company::query()->create(['name' => 'PASSEG Segurança e Medicina do Trabalho', 'cnpj' => self::CNPJ, 'is_active' => true]);
    }

    public function test_cnpj_padrao_vincula_so_a_empresa_passeg_de_producao(): void
    {
        // Valor padrão do config, sem variável de ambiente (como no Coolify).
        $default = (require config_path('tenants.php'))['tenants']['passeg']['client_company_cnpj'];
        $this->assertSame('14.281.966/0001-59', $default);
        config(['tenants.tenants.passeg.client_company_cnpj' => $default]);

        $provisioner = app(TenantAccessProvisioner::class);
        $passeg = Company::query()->create(['name' => 'PASSEG SEGURANCA E MEDICINA DO TRABALHO LTDA', 'cnpj' => '14281966000159', 'is_active' => true]);
        $other = Company::query()->create(['name' => 'Outra Cliente', 'cnpj' => '14.281.966/0002-30', 'is_active' => true]);
        $noCnpj = Company::query()->create(['name' => 'PASSEG (sem CNPJ)', 'is_active' => true]);

        // Comparação só pelos dígitos: config com máscara, empresa sem.
        $this->assertSame('passeg', $provisioner->linkedTenantFor($passeg)?->key);
        $this->assertNull($provisioner->linkedTenantFor($other));
        $this->assertNull($provisioner->linkedTenantFor($noCnpj), 'O nome não vincula');
        $this->assertNull($provisioner->linkedTenantFor($this->passeg), 'CNPJ diferente não vincula');
    }

    public function test_sync_provisions_only_active_accesses_without_login_and_is_idempotent(): void
    {
        // Acessos que existiam antes de a funcionalidade estar ligada (sem login no /passeg).
        $ana = $this->legacyAccess('Ana Lima', 'ana@passeg.test');
        $bruno = $this->legacyAccess('Bruno Reis', 'bruno@passeg.test');
        $inactive = $this->legacyAccess('Carla Inativa', 'carla@passeg.test', active: false);

        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.sync', $this->passeg))
            ->assertRedirect(route('admin.companies.users.index', $this->passeg))
            ->assertSessionHas('success');

        $this->assertNotNull($this->passegUser('ana@passeg.test'));
        $this->assertNotNull($this->passegUser('bruno@passeg.test'));
        $this->assertNull($this->inPasseg(fn () => User::query()->where('email', 'carla@passeg.test')->first()), 'Acesso inativo não é provisionado');
        // O primeiro sincronizado vira Owner; os demais, membros sem permissões.
        $this->assertTrue($this->inPasseg(fn () => $this->passegUser('ana@passeg.test')->isOwner()));
        $this->assertFalse($this->inPasseg(fn () => $this->passegUser('bruno@passeg.test')->isOwner()));
        $this->assertEqualsCanonicalizing(['ana@passeg.test', 'bruno@passeg.test'], $this->mailedTo);

        $audits = TenantAccessAuditLog::query()->where('action', TenantAccessAuditLog::ACTION_PROVISIONED)->count();
        $this->assertSame(2, $audits);

        // Segunda vez: nada novo, nenhum convite, nenhuma duplicata.
        $this->mailedTo = [];
        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.sync', $this->passeg))->assertRedirect();
        $this->assertSame([], $this->mailedTo);
        $this->assertSame(2, $this->inPasseg(fn () => User::query()->whereNotNull('provisioned_from_user_id')->count()));
        $this->assertSame(2, TenantAccessAuditLog::query()->where('action', TenantAccessAuditLog::ACTION_PROVISIONED)->count());
    }

    public function test_sync_reports_email_conflict_and_still_provisions_the_others(): void
    {
        $this->inPasseg(fn () => User::factory()->talentsOwner()->create(['email' => 'ana@passeg.test', 'name' => 'Ana criada lá']));
        $this->legacyAccess('Ana Lima', 'ana@passeg.test');
        $this->legacyAccess('Bruno Reis', 'bruno@passeg.test');

        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.sync', $this->passeg))
            ->assertSessionHas('error');

        $this->assertNotNull($this->passegUser('bruno@passeg.test'));
        $this->assertSame('Ana criada lá', $this->passegUser('ana@passeg.test')->name, 'Conta criada direto no /passeg nunca é alterada');
        $this->assertNull($this->passegUser('ana@passeg.test')->provisioned_from_user_id);
    }

    public function test_index_shows_state_per_access_plan_and_nothing_for_unlinked_company(): void
    {
        $this->legacyAccess('Ana Lima', 'ana@passeg.test');
        $this->legacyAccess('Bruno Reis', 'bruno@passeg.test');
        $other = Company::query()->create(['name' => 'Outra Cliente', 'cnpj' => '11.111.111/0001-11', 'is_active' => true]);
        $this->legacyAccess('Dora', 'dora@outra.test', $other);

        $this->actingAsMfa($this->owner)->get(route('admin.companies.users.index', $this->passeg))
            ->assertOk()->assertInertia(fn ($page) => $page
            ->where('tenantAccess.name', 'PASSEG')
            ->where('tenantAccess.address', fn ($v) => str_ends_with((string) $v, '/passeg'))
            ->has('tenantAccess.plan', 2)
            ->where('tenantAccess.plan.0.owner', true)
            ->where('tenantAccess.plan.1.owner', false)
            ->where('users.0.tenant_state', 'unsynced')
            ->where('users.1.tenant_state', 'unsynced'));

        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.sync', $this->passeg));

        $this->actingAsMfa($this->owner)->get(route('admin.companies.users.index', $this->passeg))
            ->assertInertia(fn ($page) => $page
                ->has('tenantAccess.plan', 0)
                ->where('users.0.tenant_state', 'pending')
                ->where('users.1.tenant_state', 'pending'));

        // Quem define a senha no /passeg passa a «Vinculado».
        $this->inPasseg(fn () => User::query()->where('email', 'ana@passeg.test')->update(['password_set_at' => now()]));
        $this->actingAsMfa($this->owner)->get(route('admin.companies.users.index', $this->passeg))
            ->assertInertia(fn ($page) => $page->where('users.0.tenant_state', 'linked'));

        // Empresa não vinculada: nada de sincronização e as rotas respondem 404.
        $this->actingAsMfa($this->owner)->get(route('admin.companies.users.index', $other))
            ->assertOk()->assertInertia(fn ($page) => $page->where('tenantAccess', null)->where('users.0.tenant_state', null));
        $dora = User::query()->where('email', 'dora@outra.test')->firstOrFail();
        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.sync', $other))->assertNotFound();
        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.owner', [$other, $dora]))->assertNotFound();
        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.invitation', [$other, $dora]))->assertNotFound();
        $this->assertNull($this->inPasseg(fn () => User::query()->where('email', 'dora@outra.test')->first()));
    }

    public function test_owner_is_unique_and_switch_is_audited(): void
    {
        $ana = $this->legacyAccess('Ana Lima', 'ana@passeg.test');
        $bruno = $this->legacyAccess('Bruno Reis', 'bruno@passeg.test');
        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.sync', $this->passeg));
        $this->assertTrue($this->inPasseg(fn () => $this->passegUser('ana@passeg.test')->isOwner()));

        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.owner', [$this->passeg, $bruno]))->assertRedirect();

        $this->inPasseg(function () {
            $this->assertTrue($this->passegUser('bruno@passeg.test')->isOwner());
            $this->assertFalse($this->passegUser('ana@passeg.test')->isOwner());
            $owners = UserWorkspace::query()->where('is_owner', true)->count();
            $this->assertSame(1, $owners, 'Só um Owner por vez');
        });
        $log = TenantAccessAuditLog::query()->where('action', TenantAccessAuditLog::ACTION_OWNER_CHANGED)->firstOrFail();
        $this->assertSame($bruno->id, $log->source_user_id);
        $this->assertSame($this->owner->id, $log->actor_user_id);
        $this->assertSame(['ana@passeg.test'], $log->details['previous_owners']);

        // Repetir para quem já é Owner não troca nada nem duplica a auditoria.
        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.owner', [$this->passeg, $bruno]));
        $this->assertSame(1, TenantAccessAuditLog::query()->where('action', TenantAccessAuditLog::ACTION_OWNER_CHANGED)->count());
    }

    public function test_owner_requires_a_synced_active_access(): void
    {
        $ana = $this->legacyAccess('Ana Lima', 'ana@passeg.test');

        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.owner', [$this->passeg, $ana]))
            ->assertSessionHas('error');
        $this->assertSame(0, TenantAccessAuditLog::query()->count());
    }

    public function test_resend_invitation_goes_out_with_the_passeg_brand_and_is_audited(): void
    {
        $ana = $this->legacyAccess('Ana Lima', 'ana@passeg.test');
        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.sync', $this->passeg));
        $this->mailedTo = [];
        $this->travel(61)->seconds(); // 1 envio por minuto por Acesso

        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.invitation', [$this->passeg, $ana]))->assertRedirect();

        $this->assertSame(['ana@passeg.test'], $this->mailedTo);
        $this->assertSame(1, TenantAccessAuditLog::query()->where('action', TenantAccessAuditLog::ACTION_INVITATION_RESENT)->count());
    }

    public function test_resend_invitation_without_a_synced_login_sends_nothing(): void
    {
        $bia = $this->legacyAccess('Bia', 'bia@passeg.test');

        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.invitation', [$this->passeg, $bia]))
            ->assertSessionHas('error');
        $this->assertSame([], $this->mailedTo);
    }

    public function test_only_admins_who_can_edit_clients_may_use_the_actions(): void
    {
        $ana = $this->legacyAccess('Ana Lima', 'ana@passeg.test');
        $viewer = $this->adminWith([[AdminPermissionModule::Companies, PermissionAction::View], [AdminPermissionModule::Companies, PermissionAction::Create]]);
        $editor = $this->adminWith([[AdminPermissionModule::Companies, PermissionAction::View], [AdminPermissionModule::Companies, PermissionAction::Create], [AdminPermissionModule::Companies, PermissionAction::Edit]]);

        $this->actingAsMfa($viewer)->post(route('admin.companies.tenant-access.sync', $this->passeg))->assertForbidden();
        $this->actingAsMfa($viewer)->post(route('admin.companies.tenant-access.owner', [$this->passeg, $ana]))->assertForbidden();
        $this->actingAsMfa($viewer)->post(route('admin.companies.tenant-access.invitation', [$this->passeg, $ana]))->assertForbidden();
        $this->assertNull($this->inPasseg(fn () => User::query()->where('email', 'ana@passeg.test')->first()));

        $this->actingAsMfa($editor)->post(route('admin.companies.tenant-access.sync', $this->passeg))->assertRedirect();
        $this->assertNotNull($this->passegUser('ana@passeg.test'));
        $audit = TenantAccessAuditLog::query()->firstOrFail();
        $this->assertSame($editor->id, $audit->actor_user_id);
    }

    public function test_sync_never_reads_or_writes_the_other_tenants_data_outside_the_provisioner(): void
    {
        $this->legacyAccess('Ana Lima', 'ana@passeg.test');
        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.sync', $this->passeg));

        // O login do /passeg e a auditoria ficam com a chave do lado de quem gravou; nada vaza para o outro lado.
        $this->assertSame(0, User::query()->where('email', 'ana@passeg.test')->where('provisioned_from_user_id', '!=', null)->count());
        $this->assertSame(1, $this->inPasseg(fn () => User::query()->where('email', 'ana@passeg.test')->count()));
        $this->assertSame(0, $this->inPasseg(fn () => TenantAccessAuditLog::query()->count()));
    }

    private function legacyAccess(string $name, string $email, ?Company $company = null, bool $active = true): User
    {
        $company ??= $this->passeg;
        $user = User::query()->create([
            'name' => $name, 'email' => $email, 'password' => bcrypt('x'), 'role' => UserRole::CompanyAdmin,
            'company_id' => $company->id, 'email_verified_at' => now(), 'is_active' => $active,
        ]);
        $workspaces = app(WorkspaceManager::class);
        $workspaces->createCompanyWorkspace($user, $company->id, UserRole::CompanyAdmin, $active);
        $workspaces->syncLegacyUserColumns($user);

        return $user;
    }

    private function passegUser(string $email): User
    {
        return $this->inPasseg(fn () => User::query()->where('email', $email)->firstOrFail());
    }

    /** @param list<array{0: AdminPermissionModule, 1: PermissionAction}> $grants */
    private function adminWith(array $grants): User
    {
        $user = User::factory()->superAdmin()->mfaVerified()->create(['is_owner' => false]);
        $workspaceId = $user->workspaces()->firstOrFail()->id;
        foreach ($grants as [$module, $action]) {
            AdminUserPermission::query()->create(['user_workspace_id' => $workspaceId, 'module' => $module, 'action' => $action]);
        }

        return $user;
    }
}
