<?php

namespace Tests\Feature\Tenancy;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\TenantAccessAuditLog;
use App\Models\User;
use App\Support\WorkspaceManager;
use App\Tenancy\TenantAccessProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Rotina `tenants:provision-accesses` (a cada 10 min): provisiona no /passeg os Acessos ativos da empresa vinculada
 * que ainda não têm login (inclusive os anteriores à funcionalidade e os que falharam), idempotente, sem reenviar
 * convite pendente; empresa não vinculada não gera nada.
 */
class TenantAccessRoutineTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    /** @var list<array{to: string, subject: string}> */
    private array $sent = [];

    private bool $failMail = false;

    private Company $passeg;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenants.tenants.passeg.client_company_cnpj' => '14.281.966/0001-59']);
        Event::listen(MessageSending::class, function (MessageSending $event): void {
            if ($this->failMail) {
                throw new TransportException('SMTP fora do ar');
            }
            $this->sent[] = ['to' => $event->message->getTo()[0]->getAddress(), 'subject' => (string) $event->message->getSubject()];
        });
        $this->passeg = Company::query()->create(['name' => 'PASSEG SEGURANCA E MEDICINA DO TRABALHO LTDA', 'cnpj' => '14281966000159', 'is_active' => true]);
    }

    public function test_routine_is_scheduled_every_ten_minutes(): void
    {
        Artisan::call('schedule:list');
        $line = collect(explode("\n", Artisan::output()))->first(fn ($l) => str_contains($l, 'tenants:provision-accesses'));

        $this->assertNotNull($line, 'Rotina não agendada');
        $this->assertStringContainsString('*/10 * * * *', (string) preg_replace('/\s+/', ' ', $line));
    }

    public function test_routine_provisions_existing_accesses_with_roles_and_is_idempotent(): void
    {
        // Acessos anteriores à funcionalidade (ex.: Tais e Sued), sem login no /passeg.
        $tais = $this->legacyAccess('Tais', 'tais@passeg.test', UserRole::CompanyAdmin);
        $sued = $this->legacyAccess('Sued', 'sued@passeg.test', UserRole::CompanyUser);
        $inactive = $this->legacyAccess('Inativa', 'inativa@passeg.test', UserRole::CompanyUser, active: false);

        $this->artisan('tenants:provision-accesses')->assertSuccessful();

        $this->inPasseg(function () use ($tais, $sued) {
            $t = User::query()->where('provisioned_from_user_id', $tais->id)->firstOrFail();
            $s = User::query()->where('provisioned_from_user_id', $sued->id)->firstOrFail();
            $this->assertTrue($t->isOwner(), 'Administrador da empresa = Owner');
            $this->assertFalse($s->isOwner(), 'Usuário da empresa = admin sem permissões');
            $this->assertSame(UserRole::SuperAdmin, $s->role);
            $this->assertSame(2, User::query()->count(), 'Acesso inativo não é provisionado');
        });
        $this->assertEqualsCanonicalizing(['tais@passeg.test', 'sued@passeg.test'], array_column($this->sent, 'to'));
        $this->assertSame(['Convite — equipe administrativa PASSEG'], array_values(array_unique(array_column($this->sent, 'subject'))));
        $this->assertSame(2, TenantAccessAuditLog::query()->where('action', TenantAccessAuditLog::ACTION_PROVISIONED)->count());

        // Segunda rodada: nada muda, nenhum e-mail, nenhuma auditoria nova.
        $this->sent = [];
        $audits = TenantAccessAuditLog::query()->count();
        $this->artisan('tenants:provision-accesses')->assertSuccessful();
        $this->assertSame([], $this->sent);
        $this->assertSame($audits, TenantAccessAuditLog::query()->count());
        $this->assertSame(2, $this->inPasseg(fn () => User::query()->count()));
        $this->assertNotNull($inactive->id);
    }

    public function test_routine_resends_only_the_invitation_that_never_went_out(): void
    {
        $this->failMail = true;
        $tais = $this->legacyAccess('Tais', 'tais@passeg.test', UserRole::CompanyAdmin);
        $this->artisan('tenants:provision-accesses')->assertSuccessful();

        $this->assertNotNull($this->inPasseg(fn () => User::query()->where('provisioned_from_user_id', $tais->id)->value('id')), 'Login criado mesmo com o e-mail fora do ar');
        $this->assertSame(1, TenantAccessAuditLog::query()->where('action', TenantAccessAuditLog::ACTION_FAILED)->count());

        // E-mail volta: a próxima rodada envia o convite que faltou, uma vez só.
        $this->failMail = false;
        $this->artisan('tenants:provision-accesses')->assertSuccessful();
        $this->artisan('tenants:provision-accesses')->assertSuccessful();
        $this->assertSame(['tais@passeg.test'], array_column($this->sent, 'to'));

        // Senha definida lá: nunca mais recebe convite.
        $this->inPasseg(fn () => User::query()->where('provisioned_from_user_id', $tais->id)->update(['password_set_at' => now(), 'invitation_sent_at' => null]));
        $this->sent = [];
        $this->artisan('tenants:provision-accesses')->assertSuccessful();
        $this->assertSame([], $this->sent);
    }

    public function test_routine_ignores_companies_that_are_not_linked(): void
    {
        $other = Company::query()->create(['name' => 'Outra Cliente', 'cnpj' => '11.111.111/0001-11', 'is_active' => true]);
        $this->legacyAccess('Dora', 'dora@outra.test', UserRole::CompanyAdmin, company: $other);
        config(['tenants.tenants.passeg.client_company_cnpj' => null]);
        $this->legacyAccess('Tais', 'tais@passeg.test', UserRole::CompanyAdmin);

        $this->artisan('tenants:provision-accesses')->assertSuccessful();

        $this->assertSame(0, $this->inPasseg(fn () => User::query()->count()));
        $this->assertSame([], $this->sent);
        // Nenhum Acesso tocado (a cópia automática de catálogos do NR-1 tem auditoria própria).
        $this->assertSame(0, TenantAccessAuditLog::query()->where('action', '!=', TenantAccessAuditLog::ACTION_CATALOGS_COPIED)->count());
    }

    public function test_routine_running_inside_the_passeg_tenant_does_nothing(): void
    {
        $this->legacyAccess('Tais', 'tais@passeg.test', UserRole::CompanyAdmin);

        $counts = $this->inPasseg(fn () => app(TenantAccessProvisioner::class)->reconcileAll());

        $this->assertSame([], $counts);
        $this->assertSame(0, $this->inPasseg(fn () => User::query()->count()));
    }

    private function legacyAccess(string $name, string $email, UserRole $role, bool $active = true, ?Company $company = null): User
    {
        $company ??= $this->passeg;
        $user = User::query()->create([
            'name' => $name, 'email' => $email, 'password' => bcrypt('x'), 'role' => $role,
            'company_id' => $company->id, 'email_verified_at' => now(), 'is_active' => $active,
        ]);
        $workspaces = app(WorkspaceManager::class);
        $workspaces->createCompanyWorkspace($user, $company->id, $role, $active);
        $workspaces->syncLegacyUserColumns($user);

        return $user;
    }
}
