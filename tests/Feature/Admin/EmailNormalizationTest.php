<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use App\Support\WorkspaceManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * E-mail é gravado e procurado sem espaços e em minúsculas: «Ana@X.com » e «ana@x.com» são a mesma conta, e nunca
 * surge uma segunda. O login aceita o e-mail digitado com maiúsculas.
 */
class EmailNormalizationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
    }

    public function test_access_with_uppercase_and_spaces_reuses_the_existing_account(): void
    {
        $a = $this->company('Alfa');
        $b = $this->company('Beta');
        $existing = User::factory()->companyAdmin($a->id)->create(['email' => 'ana@x.com']);

        $this->actingAsMfa($this->owner)->post(route('admin.companies.users.store', $b), [
            'name' => 'Ana', 'email' => ' Ana@X.com ', 'role' => UserRole::CompanyUser->value, 'is_active' => true, 'permissions' => [],
        ])->assertRedirect(route('admin.companies.users.index', $b));

        $this->assertSame(1, $this->accountsFor('ana@x.com'));
        $this->assertNotNull(app(WorkspaceManager::class)->companyWorkspaceFor($existing, $b->id));
    }

    public function test_same_email_in_another_case_in_the_same_company_is_refused(): void
    {
        $a = $this->company('Alfa');
        User::factory()->companyAdmin($a->id)->create(['email' => 'ana@x.com']);

        $this->actingAsMfa($this->owner)->post(route('admin.companies.users.store', $a), [
            'name' => 'Ana', 'email' => 'ANA@x.com', 'role' => UserRole::CompanyUser->value, 'is_active' => true, 'permissions' => [],
        ])->assertSessionHasErrors('email');

        $this->assertSame(1, $this->accountsFor('ana@x.com'));
    }

    public function test_new_access_is_saved_in_lowercase(): void
    {
        $a = $this->company('Alfa');

        $this->actingAsMfa($this->owner)->post(route('admin.companies.users.store', $a), [
            'name' => 'Bia', 'email' => ' Bia@Empresa.COM ', 'role' => UserRole::CompanyUser->value, 'is_active' => true, 'permissions' => [],
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'bia@empresa.com']);
    }

    public function test_editing_an_access_with_another_users_email_in_another_case_is_refused(): void
    {
        $a = $this->company('Alfa');
        User::factory()->companyAdmin($a->id)->create(['email' => 'ana@x.com']);
        $bruno = User::factory()->companyUser($a->id)->create(['email' => 'bruno@x.com']);

        $this->actingAsMfa($this->owner)->put(route('admin.companies.users.update', [$a, $bruno]), [
            'name' => 'Bruno', 'email' => 'Ana@X.com', 'role' => UserRole::CompanyUser->value, 'is_active' => true, 'permissions' => [],
        ])->assertSessionHasErrors('email');

        $this->assertSame('bruno@x.com', $bruno->fresh()->email);
    }

    public function test_new_company_with_an_existing_email_in_another_case_is_refused(): void
    {
        User::factory()->companyAdmin($this->company('Alfa')->id)->create(['email' => 'ana@x.com']);

        $this->actingAsMfa($this->owner)->post(route('admin.companies.store'), [
            'name' => 'Nova', 'contact_email' => 'Ana@X.com ', 'is_active' => true, 'modules' => ['nr1' => true],
        ])->assertSessionHasErrors('contact_email');

        $this->assertSame(1, $this->accountsFor('ana@x.com'));
        $this->assertNull(Company::query()->where('name', 'Nova')->first());
    }

    public function test_new_company_saves_company_and_admin_email_in_lowercase(): void
    {
        $this->actingAsMfa($this->owner)->post(route('admin.companies.store'), [
            'name' => 'Nova', 'contact_email' => ' Contato@Nova.COM ', 'is_active' => true, 'modules' => ['nr1' => true],
        ])->assertRedirect();

        $this->assertSame('contato@nova.com', Company::query()->where('name', 'Nova')->value('contact_email'));
        $this->assertDatabaseHas('users', ['email' => 'contato@nova.com']);
    }

    public function test_editing_the_company_email_saves_it_in_lowercase_for_company_and_pending_admin(): void
    {
        $this->actingAsMfa($this->owner)->post(route('admin.companies.store'), [
            'name' => 'Nova', 'contact_email' => 'contato@nova.com', 'is_active' => true, 'modules' => ['nr1' => true],
        ]);
        $company = Company::query()->where('name', 'Nova')->firstOrFail();

        $this->actingAsMfa($this->owner)->put(route('admin.companies.update', $company), [
            'name' => 'Nova', 'contact_email' => ' Novo@Nova.COM ', 'is_active' => true, 'modules' => ['nr1' => true],
        ])->assertRedirect();

        $this->assertSame('novo@nova.com', $company->fresh()->contact_email);
        $this->assertSame('novo@nova.com', $company->fresh()->registrationAdmin()->email);
    }

    public function test_login_accepts_the_email_typed_with_uppercase_and_spaces(): void
    {
        $user = User::factory()->superAdmin()->create(['email' => 'carla@x.com']);

        $this->post(route('login'), ['email' => ' Carla@X.com ', 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_still_opens_an_old_account_saved_with_uppercase(): void
    {
        $user = User::factory()->superAdmin()->create(['email' => 'Davi@X.com']);

        $this->post(route('login'), ['email' => 'Davi@X.com', 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_duplicate_email_report_lists_groups_and_changes_nothing(): void
    {
        $a = $this->company('Alfa');
        $b = $this->company('Beta');
        $first = User::factory()->companyAdmin($a->id)->create(['email' => 'ana@x.com']);
        $second = User::factory()->companyUser($b->id)->create(['email' => ' Ana@X.com']);
        User::factory()->create(['email' => 'unico@x.com']);
        $before = User::query()->orderBy('id')->get(['id', 'email', 'updated_at'])->toArray();

        $this->assertSame(0, Artisan::call('users:duplicate-emails'));
        $output = Artisan::output();

        $this->assertStringContainsString('ana@x.com', $output);
        $this->assertStringContainsString("#{$first->id}", $output);
        $this->assertStringContainsString("#{$second->id}", $output);
        $this->assertStringContainsString('Alfa', $output);
        $this->assertStringContainsString('Beta', $output);
        $this->assertStringNotContainsString('unico@x.com', $output);
        $this->assertSame($before, User::query()->orderBy('id')->get(['id', 'email', 'updated_at'])->toArray());
    }

    private function company(string $name): Company
    {
        return Company::query()->create(['name' => $name, 'is_active' => true]);
    }

    private function accountsFor(string $email): int
    {
        return User::query()->whereRaw('lower(trim(email)) = ?', [$email])->count();
    }
}
