<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Mail\CompanyAdminInvitationMail;
use App\Models\Company;
use App\Models\User;
use App\Support\Companies\CompanyModuleAccess;
use App\Support\InvitationPassword;
use App\Support\WorkspaceManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/** Troca do e-mail do administrador na edição da empresa: só muda o login enquanto o cadastro está pendente. */
class CompanyAdminEmailChangeTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private const OLD = 'antigo@empresa.test';

    private const NEW = 'novo@empresa.test';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
    }

    public function test_pending_admin_follows_the_new_email_and_the_old_invitation_dies(): void
    {
        [$company, $admin] = $this->companyWithAdmin();
        $token = InvitationPassword::createToken($admin);
        $admin->forceFill(['invitation_sent_at' => now()])->save();

        $this->edit($company, self::NEW)->assertSessionHasNoErrors();

        $admin->refresh();
        $this->assertSame(self::NEW, $admin->email);
        $this->assertSame(self::NEW, $company->fresh()->contact_email);
        $this->assertNull($admin->invitation_sent_at);
        Mail::assertNothingSent();

        // O token antigo não vale nem para uma conta nova criada depois com o e-mail antigo.
        $reused = User::factory()->pendingRegistration()->create(['email' => self::OLD]);
        $this->assertFalse(InvitationPassword::tokenExists($reused, $token));
        $this->assertFalse(InvitationPassword::tokenExists($admin, $token));

        $this->actingAsMfa($this->owner)->get(route('admin.companies.show', $company))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('registrationAdminEmail', self::NEW)->where('pendingRegistration', true));

        $this->actingAsMfa($this->owner)->post(route('admin.companies.resend-invitation', $company))->assertSessionHas('success');
        Mail::assertSent(CompanyAdminInvitationMail::class, fn ($mail) => $mail->hasTo(self::NEW));
        Mail::assertNotSent(CompanyAdminInvitationMail::class, fn ($mail) => $mail->hasTo(self::OLD));
    }

    public function test_email_of_another_user_is_refused_and_nothing_changes(): void
    {
        [$company, $admin] = $this->companyWithAdmin();
        User::factory()->create(['email' => self::NEW]);
        $token = InvitationPassword::createToken($admin);

        $this->edit($company, 'NOVO@empresa.test', ['name' => 'Outro nome'])
            ->assertSessionHasErrors(['contact_email' => 'Este e-mail já está em uso por outro usuário.']);

        $this->assertSame(self::OLD, $admin->fresh()->email);
        $this->assertSame(self::OLD, $company->fresh()->contact_email);
        $this->assertNotSame('Outro nome', $company->fresh()->name);
        $this->assertTrue(InvitationPassword::tokenExists($admin->fresh(), $token));
    }

    public function test_completed_registration_keeps_the_login_email(): void
    {
        [$company, $admin] = $this->companyWithAdmin(pending: false);

        $this->edit($company, self::NEW)->assertSessionHasNoErrors()->assertSessionHas('warning');

        $this->assertSame(self::OLD, $admin->fresh()->email);
        $this->assertSame(self::NEW, $company->fresh()->contact_email);
    }

    public function test_saving_without_touching_the_email_does_not_change_the_login(): void
    {
        [$company, $admin] = $this->companyWithAdmin();
        // E-mail do login alterado em Usuários da empresa; o campo da empresa continua o antigo.
        $admin->update(['email' => 'acessos@empresa.test']);

        $this->edit($company, self::OLD)->assertSessionHasNoErrors();

        $this->assertSame('acessos@empresa.test', $admin->fresh()->email);
    }

    public function test_admin_with_access_to_another_company_keeps_the_login_email(): void
    {
        [$company, $admin] = $this->companyWithAdmin();
        $other = Company::query()->create(['name' => 'Outra', 'is_active' => true]);
        app(WorkspaceManager::class)->createCompanyWorkspace($admin, $other->id, UserRole::CompanyAdmin);

        $this->edit($company, self::NEW)->assertSessionHas('warning');

        $this->assertSame(self::OLD, $admin->fresh()->email);
    }

    public function test_company_list_shows_the_address_that_receives_the_invitation(): void
    {
        [$company] = $this->companyWithAdmin(pending: false);
        $company->update(['contact_email' => self::NEW]);

        $this->actingAsMfa($this->owner)->get(route('admin.companies.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where("registrationAdminEmails.{$company->id}", self::OLD));
    }

    public function test_passeg_pending_admin_follows_the_new_email_without_touching_talents(): void
    {
        [$talentsCompany, $talentsAdmin] = $this->companyWithAdmin();
        $talentsToken = InvitationPassword::createToken($talentsAdmin);
        $owner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());
        [$company, $admin] = $this->inPasseg(fn () => $this->companyWithAdmin());
        $token = $this->inPasseg(fn () => InvitationPassword::createToken($admin));

        $this->actingAsMfa($owner)->put("/passeg/admin/companies/{$company->id}", [
            'name' => $company->name, 'is_active' => true, 'contact_email' => self::NEW,
        ])->assertSessionHasNoErrors();

        $this->inPasseg(function () use ($admin, $token) {
            $fresh = User::query()->findOrFail($admin->id);
            $this->assertSame(self::NEW, $fresh->email);
            $old = User::factory()->pendingRegistration()->create(['email' => self::OLD]);
            $this->assertFalse(InvitationPassword::tokenExists($old, $token));
        });
        $this->assertSame(self::OLD, $talentsAdmin->fresh()->email);
        $this->assertSame(self::OLD, $talentsCompany->fresh()->contact_email);
        $this->assertTrue(InvitationPassword::tokenExists($talentsAdmin->fresh(), $talentsToken));
    }

    /** @return array{0: Company, 1: User} */
    private function companyWithAdmin(bool $pending = true): array
    {
        $company = Company::query()->create(['name' => 'Cliente', 'is_active' => true, 'contact_email' => self::OLD]);
        $factory = User::factory()->companyAdmin($company->id);
        $admin = ($pending ? $factory->pendingRegistration() : $factory)->create(['email' => self::OLD]);

        return [$company, $admin];
    }

    /** @param array<string, mixed> $extra */
    private function edit(Company $company, string $email, array $extra = [])
    {
        return $this->actingAsMfa($this->owner)->put(route('admin.companies.update', $company), $extra + [
            'name' => $company->name,
            'is_active' => true,
            'contact_email' => $email,
            'modules' => CompanyModuleAccess::state($company),
        ]);
    }
}
