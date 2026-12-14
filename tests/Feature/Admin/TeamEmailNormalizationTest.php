<?php

namespace Tests\Feature\Admin;

use App\Models\Company;
use App\Models\User;
use App\Support\WorkspaceManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Configuração → Equipe usa a mesma forma única de e-mail dos Acessos: sem espaços e em minúsculas, sem criar
 * uma segunda conta para o mesmo e-mail em outra grafia.
 */
class TeamEmailNormalizationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
    }

    public function test_team_member_with_uppercase_email_reuses_the_existing_company_account(): void
    {
        $company = Company::query()->create(['name' => 'Alfa', 'is_active' => true]);
        $existing = User::factory()->companyUser($company->id)->create(['email' => 'ana@x.com']);

        $this->store(' Ana@X.com ')->assertRedirect(route('admin.users.index'));

        $this->assertSame(1, User::query()->whereRaw('lower(trim(email)) = ?', ['ana@x.com'])->count());
        $this->assertNotNull(app(WorkspaceManager::class)->talentsWorkspaceFor($existing->fresh()));
    }

    public function test_team_email_in_another_case_of_a_member_is_refused(): void
    {
        User::factory()->superAdmin()->create(['email' => 'bia@x.com']);

        $this->store('BIA@x.com')->assertSessionHasErrors('email');

        $this->assertSame(1, User::query()->whereRaw('lower(trim(email)) = ?', ['bia@x.com'])->count());
    }

    public function test_new_team_member_is_saved_in_lowercase(): void
    {
        $this->store(' Novo@Talents.COM ')->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', ['email' => 'novo@talents.com']);
    }

    private function store(string $email)
    {
        return $this->actingAsMfa($this->owner)->post(route('admin.users.store'), [
            'name' => 'Pessoa', 'email' => $email, 'is_active' => true, 'is_commercial' => false,
        ]);
    }
}
