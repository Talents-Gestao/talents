<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Department;
use App\Models\User;
use App\Models\UserWorkspace;
use App\Support\WorkspaceManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Excluir uma empresa apaga só o que é dela: quem também tem acesso a outra empresa (ou à equipe Talents) mantém a
 * conta e os outros vínculos; a operação é tudo ou nada.
 */
class CompanyDeletionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
    }

    public function test_user_with_access_to_another_company_keeps_the_account_and_that_access(): void
    {
        $a = $this->company('Alfa');
        $b = $this->company('Beta');
        // Alfa é o workspace principal (company_id legado), como no cadastro real.
        $shared = User::factory()->companyAdmin($a->id)->create(['email' => 'dupla@example.com']);
        app(WorkspaceManager::class)->createCompanyWorkspace($shared, $b->id, UserRole::CompanyUser);
        $onlyA = User::factory()->companyAdmin($a->id)->create();

        $this->destroy($a)->assertRedirect(route('admin.companies.index'));

        $this->assertModelMissing($a);
        $this->assertModelMissing($onlyA);
        $shared->refresh();
        $this->assertNotNull(app(WorkspaceManager::class)->companyWorkspaceFor($shared, $b->id), 'O acesso à Beta continua.');
        $this->assertNull(app(WorkspaceManager::class)->companyWorkspaceFor($shared, $a->id));
        $this->assertSame($b->id, $shared->company_id, 'O workspace principal passa para a outra empresa.');
        $this->assertSame(UserRole::CompanyUser, $shared->role);
    }

    public function test_talents_member_with_access_to_the_company_keeps_the_talents_access(): void
    {
        $a = $this->company('Alfa');
        $member = User::factory()->companyAdmin($a->id)->create();
        app(WorkspaceManager::class)->createTalentsWorkspace($member);

        $this->destroy($a)->assertRedirect(route('admin.companies.index'));

        $member->refresh();
        $this->assertNotNull(app(WorkspaceManager::class)->talentsWorkspaceFor($member));
        $this->assertNull($member->company_id);
        $this->assertSame(UserRole::SuperAdmin, $member->role);
    }

    public function test_company_without_users_is_deleted(): void
    {
        $a = $this->company('Alfa');

        $this->destroy($a)->assertRedirect(route('admin.companies.index'));

        $this->assertModelMissing($a);
        $this->assertModelExists($this->owner);
    }

    public function test_only_the_data_of_the_deleted_company_goes_away(): void
    {
        $a = $this->company('Alfa');
        $b = $this->company('Beta');
        Department::query()->create(['company_id' => $a->id, 'name' => 'Setor Alfa']);
        $kept = Department::query()->create(['company_id' => $b->id, 'name' => 'Setor Beta']);
        User::factory()->companyAdmin($a->id)->create();
        $userB = User::factory()->companyAdmin($b->id)->create();

        $this->destroy($a);

        $this->assertModelExists($b);
        $this->assertModelExists($kept);
        $this->assertModelExists($userB);
        $this->assertSame(0, Department::query()->where('company_id', $a->id)->count());
        $this->assertSame(1, UserWorkspace::query()->where('company_id', $b->id)->count());
    }

    public function test_failure_in_the_middle_rolls_everything_back(): void
    {
        $a = $this->company('Alfa');
        $b = $this->company('Beta');
        $onlyA = User::factory()->companyAdmin($a->id)->create();
        $shared = User::factory()->companyAdmin($a->id)->create();
        app(WorkspaceManager::class)->createCompanyWorkspace($shared, $b->id, UserRole::CompanyUser);
        Company::deleting(fn () => throw new \RuntimeException('falha simulada'));

        $this->withoutExceptionHandling();
        try {
            $this->destroy($a);
            $this->fail('A exclusão deveria ter falhado.');
        } catch (\RuntimeException $e) {
            $this->assertSame('falha simulada', $e->getMessage());
        }

        $this->assertModelExists($a);
        $this->assertModelExists($onlyA);
        $this->assertNotNull(app(WorkspaceManager::class)->companyWorkspaceFor($onlyA->fresh(), $a->id));
        $this->assertSame($a->id, $shared->fresh()->company_id);
        $this->assertSame(2, $shared->workspaces()->count());
    }

    private function company(string $name): Company
    {
        return Company::query()->create(['name' => $name, 'is_active' => true]);
    }

    private function destroy(Company $company)
    {
        return $this->actingAsMfa($this->owner)->delete(route('admin.companies.destroy', $company));
    }
}
