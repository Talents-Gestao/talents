<?php

namespace Tests\Feature\Client;

use App\Models\Company;
use App\Models\Department;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesPassegTenant;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * Setores e cargos no portal: cadastro e renomeação na própria listagem; os endereços /create e
 * /{id}/edit do resource levam a ela (antes davam erro: o controller não tinha os métodos).
 */
class DepartmentsAndPositionsTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;
    use UsesPassegTenant;

    /**
     * @return array<string, array{class-string, string, string}>
     */
    public static function resources(): array
    {
        return [
            'setores' => [Department::class, 'departments', 'Client/Departments/Index'],
            'cargos' => [Position::class, 'positions', 'Client/Positions/Index'],
        ];
    }

    #[DataProvider('resources')]
    public function test_create_and_edit_lead_to_the_list_in_talents_and_passeg(string $model, string $path, string $page): void
    {
        foreach (['' => fn ($callback) => $callback(), '/passeg' => fn ($callback) => $this->inPasseg($callback)] as $prefix => $within) {
            [$admin, $item] = $within(function () use ($model) {
                $company = Company::query()->create(['name' => 'Empresa '.uniqid(), 'is_active' => true]);
                $this->subscribeCompanyToNr1($company);
                $admin = User::factory()->companyAdmin($company->id)->mfaVerified()->create(['company_id' => $company->id]);

                return [$admin, $model::query()->create(['company_id' => $company->id, 'name' => 'Original'])];
            });

            $this->actingAsMfa($admin)->get("{$prefix}/client/{$path}/create")
                ->assertRedirect(url("{$prefix}/client/{$path}"));

            $this->actingAsMfa($admin)->get("{$prefix}/client/{$path}/{$item->id}/edit")
                ->assertRedirect(url("{$prefix}/client/{$path}?editar={$item->id}"));

            $this->actingAsMfa($admin)->get("{$prefix}/client/{$path}?editar={$item->id}")
                ->assertOk()
                ->assertInertia(fn (Assert $inertia) => $inertia->component($page)->where('editingId', $item->id));

            $this->actingAsMfa($admin)->post("{$prefix}/client/{$path}", ['name' => 'Novo'])->assertRedirect();
            $this->actingAsMfa($admin)->put("{$prefix}/client/{$path}/{$item->id}", ['name' => 'Renomeado'])->assertRedirect();

            $within(function () use ($model, $item) {
                $this->assertSame('Renomeado', $model::query()->findOrFail($item->id)->name);
                $this->assertTrue($model::query()->where('company_id', $item->company_id)->where('name', 'Novo')->exists());
            });
        }
    }

    #[DataProvider('resources')]
    public function test_edit_of_another_company_is_refused(string $model, string $path): void
    {
        $company = Company::query()->create(['name' => 'Empresa A', 'is_active' => true]);
        $this->subscribeCompanyToNr1($company);
        $other = Company::query()->create(['name' => 'Empresa B', 'is_active' => true]);
        $admin = User::factory()->companyAdmin($company->id)->mfaVerified()->create(['company_id' => $company->id]);
        $foreign = $model::query()->create(['company_id' => $other->id, 'name' => 'Alheio']);

        $this->actingAsMfa($admin)->get("/client/{$path}/{$foreign->id}/edit")->assertForbidden();
        $this->actingAsMfa($admin)->put("/client/{$path}/{$foreign->id}", ['name' => 'X'])->assertForbidden();
        $this->assertSame('Alheio', $foreign->fresh()->name);
    }
}
