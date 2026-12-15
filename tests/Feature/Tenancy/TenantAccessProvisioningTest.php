<?php

namespace Tests\Feature\Tenancy;

use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Models\AdminUserPermission;
use App\Models\Company;
use App\Models\TenantAccessAuditLog;
use App\Models\User;
use App\Support\WorkspaceManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Acesso cadastrado na empresa PASSEG (cliente da Talents, achada pelo CNPJ do config) vira login no inquilino
 * passeg: Owner se for o primeiro, membro sem permissões nos demais; senha própria por convite com a marca PASSEG;
 * desativar, reativar, editar e excluir sincronizam; conta criada direto no /passeg nunca é tocada.
 */
class TenantAccessProvisioningTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private const CNPJ = '12.345.678/0001-90';

    /** @var list<array{to: string, from: string, html: string}> */
    private array $sent = [];

    private User $talentsOwner;

    private Company $passegClient;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenants.tenants.passeg.client_company_cnpj' => '12345678000190']);
        Event::listen(MessageSending::class, function (MessageSending $event): void {
            $this->sent[] = [
                'to' => $event->message->getTo()[0]->getAddress(),
                'from' => (string) $event->message->getFrom()[0]->getName(),
                'html' => (string) $event->message->getHtmlBody(),
            ];
        });

        $this->talentsOwner = User::factory()->talentsOwner()->mfaVerified()->create();
        $this->passegClient = Company::query()->create(['name' => 'PASSEG Segurança e Medicina do Trabalho', 'cnpj' => self::CNPJ, 'is_active' => true]);
    }

    public function test_first_access_becomes_the_passeg_owner_with_a_passeg_invitation(): void
    {
        $this->createAccess($this->passegClient, 'Ana Lima', 'ana@passeg.test')->assertRedirect();

        $talentsUser = User::query()->where('email', 'ana@passeg.test')->firstOrFail();
        $passegUser = $this->passegUser('ana@passeg.test');

        $this->assertSame('passeg', $passegUser->tenant_key);
        $this->assertSame($talentsUser->id, $passegUser->provisioned_from_user_id);
        $this->assertNotSame($talentsUser->password, $passegUser->password, 'Hash de senha nunca é copiado.');
        $this->assertTrue($this->inPasseg(fn () => $passegUser->fresh()->isOwner()), 'Primeiro acesso vira Owner da PASSEG.');

        $passegMail = collect($this->sent)->firstWhere('from', 'PASSEG - NR-1');
        $this->assertNotNull($passegMail, 'Convite com a marca PASSEG.');
        $this->assertSame('ana@passeg.test', $passegMail['to']);
        $this->assertStringContainsString('/passeg/reset-password/', $passegMail['html']);
        $this->assertStringNotContainsString('Talents', $passegMail['html']);

        $this->assertDatabaseHas('tenant_access_audit_logs', [
            'tenant_key' => 'talents', 'target_tenant' => 'passeg', 'action' => TenantAccessAuditLog::ACTION_PROVISIONED,
            'company_id' => $this->passegClient->id, 'source_user_id' => $talentsUser->id, 'target_user_id' => $passegUser->id,
            'actor_user_id' => $this->talentsOwner->id,
        ]);
    }

    public function test_next_accesses_become_team_members_without_permissions(): void
    {
        $this->createAccess($this->passegClient, 'Ana Lima', 'ana@passeg.test');
        $this->createAccess($this->passegClient, 'Bruno Reis', 'bruno@passeg.test', 'company_user');

        $bruno = $this->passegUser('bruno@passeg.test');
        $this->inPasseg(function () use ($bruno) {
            $workspace = app(WorkspaceManager::class)->talentsWorkspaceFor($bruno);
            $this->assertSame(WorkspaceType::Talents, $workspace->workspace_type);
            $this->assertSame(UserRole::SuperAdmin, $workspace->role);
            $this->assertFalse((bool) $workspace->is_owner);
            $this->assertSame(0, AdminUserPermission::query()->where('user_workspace_id', $workspace->id)->count());
            $this->assertFalse($bruno->fresh()->isOwner());
        });
    }

    public function test_company_admin_access_is_owner_even_with_another_owner_and_role_change_is_synced(): void
    {
        $this->inPasseg(function () {
            $owner = User::factory()->talentsOwner()->create(['email' => 'dona@passeg.test']);
            $this->assertTrue($owner->isOwner());
        });

        // Administrador da empresa = Owner (pode haver mais de um); Usuário da empresa = membro sem permissões.
        $this->createAccess($this->passegClient, 'Ana Lima', 'ana@passeg.test');
        $this->createAccess($this->passegClient, 'Bruno Reis', 'bruno@passeg.test', 'company_user');
        $this->assertTrue($this->inPasseg(fn () => $this->passegUser('ana@passeg.test')->isOwner()));
        $this->assertTrue($this->inPasseg(fn () => $this->passegUser('dona@passeg.test')->isOwner()));
        $this->assertFalse($this->inPasseg(fn () => $this->passegUser('bruno@passeg.test')->isOwner()));

        // Trocar o papel do Acesso troca o perfil lá.
        $bruno = User::query()->where('email', 'bruno@passeg.test')->firstOrFail();
        $this->updateAccess($bruno, 'Bruno Reis', 'bruno@passeg.test', true)->assertRedirect();
        $this->assertTrue($this->inPasseg(fn () => $this->passegUser('bruno@passeg.test')->isOwner()));
        $ana = User::query()->where('email', 'ana@passeg.test')->firstOrFail();
        $this->actingAsMfa($this->talentsOwner)->put(route('admin.companies.users.update', [$this->passegClient, $ana]), [
            'name' => 'Ana Lima', 'email' => 'ana@passeg.test', 'role' => 'company_user', 'is_active' => true, 'permissions' => [],
        ])->assertRedirect();
        $this->assertFalse($this->inPasseg(fn () => $this->passegUser('ana@passeg.test')->isOwner()));
    }

    public function test_access_in_any_other_company_creates_nothing_in_passeg(): void
    {
        $other = Company::query()->create(['name' => 'Outra Cliente', 'cnpj' => '98.765.432/0001-10', 'is_active' => true]);

        $this->createAccess($other, 'Carla Souza', 'carla@outra.test')->assertRedirect();

        $this->assertTrue(User::query()->where('email', 'carla@outra.test')->exists());
        $this->assertSame(0, $this->inPasseg(fn () => User::query()->count()));
        $this->assertSame(0, DB::table('users')->where('tenant_key', 'passeg')->count());
        $this->assertSame(0, TenantAccessAuditLog::query()->count());
    }

    public function test_without_configured_cnpj_nothing_is_provisioned(): void
    {
        config(['tenants.tenants.passeg.client_company_cnpj' => null]);

        $this->createAccess($this->passegClient, 'Ana Lima', 'ana@passeg.test')->assertRedirect();

        $this->assertSame(0, DB::table('users')->where('tenant_key', 'passeg')->count());
    }

    public function test_deactivate_reactivate_edit_and_remove_are_synced(): void
    {
        $this->createAccess($this->passegClient, 'Ana Lima', 'ana@passeg.test');
        $this->createAccess($this->passegClient, 'Bruno Reis', 'bruno@passeg.test');
        $talentsUser = User::query()->where('email', 'bruno@passeg.test')->firstOrFail();

        // Desativar.
        $this->updateAccess($talentsUser, 'Bruno Reis', 'bruno@passeg.test', false)->assertRedirect();
        $this->assertPassegActive('bruno@passeg.test', false);

        // Reativar.
        $this->updateAccess($talentsUser, 'Bruno Reis', 'bruno@passeg.test', true)->assertRedirect();
        $this->assertPassegActive('bruno@passeg.test', true);

        // Editar nome e e-mail.
        $this->updateAccess($talentsUser, 'Bruno R. Reis', 'bruno.reis@passeg.test', true)->assertRedirect();
        $passegUser = $this->passegUser('bruno.reis@passeg.test');
        $this->assertSame('Bruno R. Reis', $passegUser->name);
        $this->assertNull($this->inPasseg(fn () => User::query()->where('email', 'bruno@passeg.test')->first()));

        // Excluir o Acesso: o login da PASSEG é desativado, não excluído.
        $this->actingAsMfa($this->talentsOwner)
            ->delete(route('admin.companies.users.destroy', [$this->passegClient, $talentsUser]))
            ->assertRedirect();
        $this->assertPassegActive('bruno.reis@passeg.test', false);
        $this->assertTrue($this->inPasseg(fn () => User::query()->whereKey($passegUser->id)->exists()));

        $this->assertSame(
            [
                TenantAccessAuditLog::ACTION_PROVISIONED,
                TenantAccessAuditLog::ACTION_DEACTIVATED,
                TenantAccessAuditLog::ACTION_REACTIVATED,
                TenantAccessAuditLog::ACTION_UPDATED,
                TenantAccessAuditLog::ACTION_DEACTIVATED,
            ],
            TenantAccessAuditLog::query()->where('source_user_id', $talentsUser->id)->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_talents_password_is_refused_in_passeg_until_the_invitation_is_used(): void
    {
        $this->createAccess($this->passegClient, 'Ana Lima', 'ana@passeg.test');
        User::query()->where('email', 'ana@passeg.test')->firstOrFail()->forceFill(['password' => bcrypt('Senha-Talents-2026!')])->save();

        $this->post('/passeg/login', ['email' => 'ana@passeg.test', 'password' => 'Senha-Talents-2026!']);
        $this->assertGuest();

        // Define a senha pelo link do convite da PASSEG.
        $passegMail = collect($this->sent)->firstWhere('from', 'PASSEG - NR-1');
        $this->assertSame(1, preg_match('#/passeg/reset-password/([^?"&\s]+)#', $passegMail['html'], $match));
        $this->post('/passeg/reset-password', [
            'token' => $match[1], 'email' => 'ana@passeg.test',
            'password' => 'Senha-Passeg-2026!', 'password_confirmation' => 'Senha-Passeg-2026!',
        ])->assertSessionHasNoErrors();

        $this->post('/passeg/login', ['email' => 'ana@passeg.test', 'password' => 'Senha-Talents-2026!']);
        $this->assertGuest();

        $response = $this->post('/passeg/login', ['email' => 'ana@passeg.test', 'password' => 'Senha-Passeg-2026!']);
        $this->assertStringContainsString('/passeg/', (string) $response->headers->get('Location'));
        $this->assertStringNotContainsString('login', (string) $response->headers->get('Location'));

        // A senha da Talents continua a da Talents.
        $this->assertTrue(password_verify('Senha-Talents-2026!', User::query()->where('email', 'ana@passeg.test')->value('password')));
    }

    public function test_account_created_directly_in_passeg_is_never_touched_and_the_failure_stays_off_screen(): void
    {
        $direct = $this->inPasseg(fn () => User::factory()->superAdmin()->create(['email' => 'ana@passeg.test', 'name' => 'Ana da PASSEG']));

        $this->createAccess($this->passegClient, 'Ana Lima', 'ana@passeg.test')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Acesso criado. Enviamos o e-mail para definir a senha para ana@passeg.test.');

        $this->assertTrue(User::query()->where('email', 'ana@passeg.test')->exists(), 'O Acesso da Talents é criado mesmo assim.');
        $untouched = $this->inPasseg(fn () => User::query()->findOrFail($direct->id));
        $this->assertSame('Ana da PASSEG', $untouched->name);
        $this->assertNull($untouched->provisioned_from_user_id);
        $failed = TenantAccessAuditLog::query()->where('action', TenantAccessAuditLog::ACTION_FAILED)->sole();
        $this->assertSame('provision', $failed->details['step']);

        // A rotina tenta de novo sem repetir a mesma falha na auditoria.
        $this->artisan('tenants:provision-accesses')->assertSuccessful();
        $this->assertSame(1, TenantAccessAuditLog::query()->where('action', TenantAccessAuditLog::ACTION_FAILED)->count());
    }

    public function test_access_screens_never_mention_the_passeg_system(): void
    {
        $this->passegClient->update(['name' => 'Cliente Vinculada']);
        $this->createAccess($this->passegClient, 'Ana Lima', 'ana@cliente.test')
            ->assertSessionHas('success', 'Acesso criado. Enviamos o e-mail para definir a senha para ana@cliente.test.');
        $ana = User::query()->where('email', 'ana@cliente.test')->firstOrFail();
        $this->assertNotNull($this->passegUser('ana@cliente.test'), 'O login lá foi criado por baixo.');

        foreach ([
            route('admin.companies.users.index', $this->passegClient),
            route('admin.companies.users.create', $this->passegClient),
            route('admin.companies.users.edit', [$this->passegClient, $ana]),
        ] as $url) {
            $response = $this->actingAsMfa($this->talentsOwner)->get($url)->assertOk();
            $page = json_encode($response->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsStringIgnoringCase('passeg', str_replace('"tenant":', '', preg_replace('/"tenant":\{[^}]*\}/', '', $page)), $url);
        }

        foreach (['resources/js/Pages/Admin/Companies/Users/Index.vue', 'resources/js/Pages/Admin/Companies/Users/Form.vue'] as $vue) {
            $code = file_get_contents(base_path($vue));
            $this->assertStringNotContainsStringIgnoringCase('passeg', $code, $vue);
            $this->assertStringNotContainsString('linkedTenant', $code, $vue);
        }
    }

    private function createAccess(Company $company, string $name, string $email, string $role = 'company_admin')
    {
        return $this->actingAsMfa($this->talentsOwner)->post(route('admin.companies.users.store', $company), [
            'name' => $name, 'email' => $email, 'role' => $role, 'is_active' => true, 'permissions' => [],
        ]);
    }

    private function updateAccess(User $user, string $name, string $email, bool $active)
    {
        return $this->actingAsMfa($this->talentsOwner)->put(route('admin.companies.users.update', [$this->passegClient, $user]), [
            'name' => $name, 'email' => $email, 'role' => 'company_admin', 'is_active' => $active, 'permissions' => [],
        ]);
    }

    private function passegUser(string $email): User
    {
        return $this->inPasseg(fn () => User::query()->where('email', $email)->firstOrFail());
    }

    private function assertPassegActive(string $email, bool $active): void
    {
        $this->inPasseg(function () use ($email, $active) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertSame($active, (bool) $user->is_active);
            $this->assertSame($active, (bool) app(WorkspaceManager::class)->talentsWorkspaceFor($user)->is_active);
        });
    }
}
