<?php

namespace Tests\Feature\Admin;

use App\Enums\LandingInterestSource;
use App\Enums\UserRole;
use App\Mail\CompanyAdminAddedMail;
use App\Mail\CompanyAdminInvitationMail;
use App\Models\Company;
use App\Models\LandingInterestSubmission;
use App\Models\User;
use App\Support\Companies\CompanyAdminAccount;
use App\Support\InvitationPassword;
use App\Support\WorkspaceManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/** O mesmo e-mail pode ser administrador de várias empresas: uma conta só, um vínculo por empresa. */
class SharedCompanyAdminEmailTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private const EMAIL = 'ana@grupo.test';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
    }

    public function test_registered_account_is_linked_and_only_told_about_it(): void
    {
        $admin = $this->createFirst();
        $admin->forceFill(['password_set_at' => now(), 'name' => 'Ana'])->save();
        InvitationPassword::deleteToken($admin);
        Mail::fake();

        // Maiúsculas e espaços: é a mesma conta.
        $response = $this->createCompany('Segunda', '  ANA@Grupo.test ');

        $second = Company::query()->where('name', 'Segunda')->firstOrFail();
        $first = Company::query()->where('name', 'Primeira')->firstOrFail();
        $response->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Empresa criada. Conta existente vinculada; o administrador já pode acessar pelo login atual.');

        $this->assertSame(1, User::query()->where('email', self::EMAIL)->count());
        $this->assertSame('Ana', $admin->fresh()->name);
        $this->assertSame($first->id, (int) $admin->fresh()->company_id, 'O workspace principal não muda.');
        $this->assertSame(UserRole::CompanyAdmin, app(WorkspaceManager::class)->companyWorkspaceFor($admin, $second->id)->role);
        $this->assertSame(self::EMAIL, $second->contact_email);
        Mail::assertSent(CompanyAdminAddedMail::class, fn ($mail) => $mail->hasTo(self::EMAIL));
        Mail::assertNotSent(CompanyAdminInvitationMail::class);
        $this->assertDatabaseCount('password_reset_tokens', 0);

        $this->assertSame($admin->id, $second->registrationAdmin()?->id);
        $this->assertFalse($second->hasPendingRegistration());
        $this->actingAsMfa($this->owner)->get(route('admin.companies.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pendingRegistrationIds', [])
                ->where("registrationAdminEmails.{$second->id}", self::EMAIL));
        $this->actingAsMfa($this->owner)->get(route('admin.companies.show', $second))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('pendingRegistration', false)->where('dashboard.users_count', 1));
    }

    public function test_pending_account_gets_a_new_invitation_and_the_old_link_dies(): void
    {
        $admin = $this->createFirst();
        $oldToken = InvitationPassword::createToken($admin);
        Mail::fake();

        $this->createCompany('Segunda', self::EMAIL)->assertSessionHasNoErrors()->assertSessionHas('success');

        $second = Company::query()->where('name', 'Segunda')->firstOrFail();
        $this->assertSame(1, User::query()->where('email', self::EMAIL)->count());
        Mail::assertSent(CompanyAdminInvitationMail::class, fn ($mail) => $mail->hasTo(self::EMAIL) && $mail->company->is($second));
        Mail::assertNotSent(CompanyAdminAddedMail::class);
        $this->assertFalse(InvitationPassword::tokenExists($admin->fresh(), $oldToken));
        $this->assertNotNull($admin->fresh()->invitation_sent_at);
        $this->assertTrue($second->hasPendingRegistration());

        Mail::fake();
        $this->actingAsMfa($this->owner)->post(route('admin.companies.resend-invitation', $second))->assertSessionHas('success');
        Mail::assertSent(CompanyAdminInvitationMail::class, fn ($mail) => $mail->hasTo(self::EMAIL));
    }

    public function test_internal_team_email_is_refused(): void
    {
        User::factory()->superAdmin()->create(['email' => 'equipe@talents.test']);

        $this->createCompany('Recusada', 'Equipe@talents.test')
            ->assertSessionHasErrors(['contact_email' => CompanyAdminAccount::RESERVED_MESSAGE]);

        $this->assertDatabaseMissing('companies', ['name' => 'Recusada']);
        Mail::assertNothingSent();
    }

    public function test_account_of_another_tenant_is_never_linked(): void
    {
        $talentsAdmin = $this->createFirst();
        $owner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        $this->actingAsMfa($owner)->post('/passeg/admin/companies', [
            'name' => 'Da Passeg', 'contact_email' => self::EMAIL, 'is_active' => true,
        ])->assertSessionHasNoErrors();

        // Inquilinos isolados: a PASSEG ganha a conta dela; a da Talents não ganha vínculo nenhum.
        $this->inPasseg(fn () => $this->assertSame(1, User::query()->where('email', self::EMAIL)->count()));
        $this->assertSame(1, $talentsAdmin->workspaces()->count());
        Mail::assertNotSent(CompanyAdminAddedMail::class);
    }

    public function test_passeg_links_its_own_account_and_refuses_its_own_team(): void
    {
        $owner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create(['email' => 'dono@passeg.test']));
        $create = fn (string $name, string $email) => $this->actingAsMfa($owner)->post('/passeg/admin/companies', [
            'name' => $name, 'contact_email' => $email, 'is_active' => true,
        ]);

        $create('Um', self::EMAIL)->assertSessionHasNoErrors();
        $create('Dois', 'ANA@grupo.test')->assertSessionHasNoErrors();
        $create('Três', 'dono@passeg.test');

        // A sessão da /passeg é outra: a recusa se confere pelo banco.
        $this->inPasseg(function () {
            $this->assertTrue(CompanyAdminAccount::isReserved('dono@passeg.test'));
            $this->assertSame(['Um', 'Dois'], Company::query()->orderBy('id')->pluck('name')->all());
            $this->assertSame(1, User::query()->where('email', self::EMAIL)->count());
            $this->assertSame(2, User::query()->where('email', self::EMAIL)->firstOrFail()->workspaces()->count());
        });
    }

    public function test_login_offers_both_companies_and_deleting_one_keeps_the_other(): void
    {
        $admin = $this->createFirst();
        $admin->forceFill(['password_set_at' => now(), 'password' => 'password'])->save();
        $this->createCompany('Segunda', self::EMAIL);
        $first = Company::query()->where('name', 'Primeira')->firstOrFail();
        $second = Company::query()->where('name', 'Segunda')->firstOrFail();

        auth()->logout();
        $this->flushSession();
        $this->post('/login', ['email' => self::EMAIL, 'password' => 'password'])
            ->assertRedirect(route('workspaces.select'));

        $workspaces = app(WorkspaceManager::class);
        foreach ([$second, $first] as $company) {
            $workspace = $workspaces->companyWorkspaceFor($admin, $company->id);
            $this->actingAs($admin->fresh())->post(route('workspaces.select.store'), ['workspace_id' => $workspace->id])
                ->assertRedirect(route('client.dashboard', absolute: false));
            $this->assertSame($company->id, (int) $admin->fresh()->company_id);
        }

        $this->actingAsMfa($this->owner)->delete(route('admin.companies.destroy', $first))->assertSessionHas('success');

        $this->assertNotNull($admin->fresh());
        $this->assertSame($second->id, (int) $admin->fresh()->company_id);
        $this->assertSame([$second->id], $admin->fresh()->workspaces()->pluck('company_id')->all());
        $this->assertSame($admin->id, $second->fresh()->registrationAdmin()?->id);
    }

    public function test_lead_with_the_email_of_a_client_account_is_converted_and_linked(): void
    {
        $admin = $this->createFirst();
        $admin->forceFill(['password_set_at' => now()])->save();
        $lead = LandingInterestSubmission::query()->create([
            'name' => 'Ana', 'company' => 'Empresa do Lead', 'email' => self::EMAIL, 'source' => LandingInterestSource::Phone,
        ]);

        $this->actingAsMfa($this->owner)->post(route('admin.landing-interest.convert', $lead))
            ->assertSessionHas('success', 'Lead convertido: empresa «Empresa do Lead» criada. Conta existente vinculada; o administrador já pode acessar pelo login atual.');

        $this->assertSame(1, User::query()->where('email', self::EMAIL)->count());
        $this->assertSame(2, $admin->workspaces()->count());
    }

    private function createFirst(): User
    {
        $this->createCompany('Primeira', self::EMAIL)->assertSessionHasNoErrors();

        return User::query()->where('email', self::EMAIL)->firstOrFail();
    }

    private function createCompany(string $name, string $email)
    {
        return $this->actingAsMfa($this->owner)->post(route('admin.companies.store'), [
            'name' => $name, 'contact_email' => $email, 'is_active' => true, 'modules' => ['nr1' => true],
        ]);
    }
}
