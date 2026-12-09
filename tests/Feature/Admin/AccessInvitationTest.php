<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use App\Support\WorkspaceManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Admin › Clientes › empresa › Acessos: o convite (definir senha) sai na hora ao criar o Acesso; falha de envio não
 * desfaz o Acesso e vira alerta; PASSEG recebe também o convite do sistema; sem convite duplicado; 1 reenvio por
 * minuto; coluna «Convite»; isolamento entre inquilinos.
 */
class AccessInvitationTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    /** @var list<array{to: string, subject: string}> */
    private array $sent = [];

    private bool $failMail = false;

    private User $owner;

    private Company $company;

    private Company $passeg;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenants.tenants.passeg.client_company_cnpj' => '14.281.966/0001-59']);
        Event::listen(MessageSending::class, function (MessageSending $event): void {
            if ($this->failMail) {
                throw new TransportException('Connection could not be established with host smtp.exemplo:587');
            }
            $this->sent[] = ['to' => $event->message->getTo()[0]->getAddress(), 'subject' => (string) $event->message->getSubject()];
        });

        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
        $this->company = Company::query()->create(['name' => 'Empresa Alfa', 'cnpj' => '11.111.111/0001-11', 'is_active' => true]);
        $this->passeg = Company::query()->create(['name' => 'PASSEG SEGURANCA E MEDICINA DO TRABALHO LTDA', 'cnpj' => '14281966000159', 'is_active' => true]);
    }

    public function test_creating_an_access_sends_the_invitation_now_and_shows_the_email(): void
    {
        $this->createAccess($this->company, 'ana@alfa.test')
            ->assertRedirect(route('admin.companies.users.index', $this->company))
            ->assertSessionHas('success', 'Acesso criado. Enviamos o e-mail para definir a senha para ana@alfa.test.');

        $this->assertSame([['to' => 'ana@alfa.test', 'subject' => 'Defina sua senha de acesso — Empresa Alfa']], $this->sent);
        $this->assertNotNull(User::query()->where('email', 'ana@alfa.test')->value('invitation_sent_at'));

        $this->actingAsMfa($this->owner)->get(route('admin.companies.users.index', $this->company))
            ->assertInertia(fn ($page) => $page->where('users.0.invitation', fn ($v) => str_starts_with($v, 'Enviado em ')));
    }

    public function test_mail_failure_keeps_the_access_and_shows_an_alert_without_technical_details(): void
    {
        $this->failMail = true;

        $this->createAccess($this->company, 'ana@alfa.test')
            ->assertRedirect(route('admin.companies.users.index', $this->company))
            ->assertSessionHas('warning', 'Acesso criado, mas não foi possível enviar o e-mail para ana@alfa.test. Use "Reenviar convite" ou tente novamente em instantes.')
            ->assertSessionMissing('success');

        $user = User::query()->where('email', 'ana@alfa.test')->firstOrFail();
        $this->assertNotNull(app(WorkspaceManager::class)->companyWorkspaceFor($user, $this->company->id), 'O Acesso continua criado');
        $this->assertNull($user->invitation_sent_at);

        $this->actingAsMfa($this->owner)->get(route('admin.companies.users.index', $this->company))
            ->assertInertia(fn ($page) => $page->where('users.0.invitation', 'Não enviado'));
    }

    public function test_passeg_access_gets_the_portal_and_the_system_invitations_with_different_subjects(): void
    {
        $this->createAccess($this->passeg, 'bia@passeg.test')
            ->assertSessionHas('success', 'Acesso criado. Enviamos o convite do portal e o convite do sistema PASSEG para bia@passeg.test.');

        $subjects = array_column($this->sent, 'subject');
        $this->assertCount(2, $this->sent);
        $this->assertContains('Defina sua senha de acesso — PASSEG SEGURANCA E MEDICINA DO TRABALHO LTDA', $subjects);
        $this->assertContains('Convite — equipe administrativa PASSEG', $subjects);
        $this->assertSame(['bia@passeg.test', 'bia@passeg.test'], array_column($this->sent, 'to'));
    }

    public function test_reused_account_with_a_pending_invitation_does_not_get_another_one(): void
    {
        $other = Company::query()->create(['name' => 'Empresa Beta', 'is_active' => true]);
        $this->createAccess($other, 'ana@alfa.test');
        $this->assertCount(1, $this->sent);

        $this->createAccess($this->company, 'ana@alfa.test')
            ->assertSessionHas('success', 'Acesso criado. ana@alfa.test já tem um convite pendente; não enviamos outro.');
        $this->assertCount(1, $this->sent);
    }

    public function test_passeg_sync_does_not_resend_a_pending_system_invitation(): void
    {
        $this->createAccess($this->passeg, 'bia@passeg.test');
        $this->sent = [];

        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.sync', $this->passeg))->assertRedirect();

        $this->assertSame([], $this->sent);
    }

    public function test_resend_is_limited_to_once_per_minute_per_access(): void
    {
        $this->createAccess($this->company, 'ana@alfa.test');
        $ana = User::query()->where('email', 'ana@alfa.test')->firstOrFail();
        $this->sent = [];

        $this->actingAsMfa($this->owner)->post(route('admin.companies.users.resend-invitation', [$this->company, $ana]))
            ->assertSessionHas('warning', 'O e-mail para ana@alfa.test acabou de ser enviado. Aguarde 1 minuto para reenviar.');
        $this->assertSame([], $this->sent);

        $this->travel(61)->seconds();
        $this->actingAsMfa($this->owner)->post(route('admin.companies.users.resend-invitation', [$this->company, $ana]))
            ->assertRedirect();
        $this->assertSame(['ana@alfa.test'], array_column($this->sent, 'to'));
    }

    public function test_resend_failure_shows_the_alert_with_the_email(): void
    {
        $this->failMail = true;
        $this->createAccess($this->company, 'ana@alfa.test');
        $ana = User::query()->where('email', 'ana@alfa.test')->firstOrFail();

        $this->actingAsMfa($this->owner)->post(route('admin.companies.users.resend-invitation', [$this->company, $ana]))
            ->assertSessionHas('warning', 'Não foi possível enviar o e-mail para ana@alfa.test. Tente novamente em instantes.');
    }

    public function test_resend_success_message(): void
    {
        $ana = $this->accessWithoutInvitation($this->company, 'ana@alfa.test');

        $this->actingAsMfa($this->owner)->post(route('admin.companies.users.resend-invitation', [$this->company, $ana]))
            ->assertSessionHas('success', 'Convite reenviado. Enviamos o e-mail para definir a senha para ana@alfa.test.');
        $this->assertSame(['ana@alfa.test'], array_column($this->sent, 'to'));
    }

    public function test_passeg_system_resend_is_also_limited_and_stays_in_the_passeg_tenant(): void
    {
        $this->createAccess($this->passeg, 'bia@passeg.test');
        $bia = User::query()->where('email', 'bia@passeg.test')->firstOrFail();
        $this->sent = [];

        $this->actingAsMfa($this->owner)->post(route('admin.companies.tenant-access.invitation', [$this->passeg, $bia]))
            ->assertRedirect();
        $this->assertSame([], $this->sent);

        // Isolamento: cada lado guarda o próprio envio; a conta do /passeg não aparece na Talents e vice-versa.
        $passegUser = $this->inPasseg(fn () => User::query()->where('email', 'bia@passeg.test')->firstOrFail());
        $this->assertNotNull($passegUser->invitation_sent_at);
        $this->assertSame('passeg', $passegUser->tenant_key);
        $this->assertSame(1, User::query()->where('email', 'bia@passeg.test')->count());
        $this->assertNotSame($bia->id, $passegUser->id);
    }

    public function test_index_shows_password_defined(): void
    {
        $ana = $this->accessWithoutInvitation($this->company, 'ana@alfa.test');
        $ana->forceFill(['password_set_at' => now()])->save();
        $this->accessWithoutInvitation($this->company, 'zeca@alfa.test');

        $this->actingAsMfa($this->owner)->get(route('admin.companies.users.index', $this->company))
            ->assertInertia(fn ($page) => $page
                ->where('users.0.invitation', 'Senha definida')
                ->where('users.1.invitation', 'Não enviado'));
    }

    private function createAccess(Company $company, string $email)
    {
        return $this->actingAsMfa($this->owner)->post(route('admin.companies.users.store', $company), [
            'name' => ucfirst(strtok($email, '@')), 'email' => $email, 'role' => 'company_user', 'is_active' => true, 'permissions' => [],
        ]);
    }

    private function accessWithoutInvitation(Company $company, string $email): User
    {
        $user = User::query()->create([
            'name' => ucfirst(strtok($email, '@')), 'email' => $email, 'password' => bcrypt('x'), 'role' => UserRole::CompanyUser,
            'company_id' => $company->id, 'email_verified_at' => now(), 'is_active' => true,
        ]);
        app(WorkspaceManager::class)->createCompanyWorkspace($user, $company->id, UserRole::CompanyUser, true);

        return $user;
    }
}
