<?php

namespace Tests\Feature\Client;

use App\Models\Company;
use App\Models\User;
use App\Support\Companies\CompanyModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * O sim ou não de cada módulo na empresa é a barreira da rota, não só do menu: com o módulo desligado, a rota
 * principal do portal recusa (403) até para o Administrador da empresa; ligado, abre.
 */
class PortalModuleAccessTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string}> módulo (chave de CompanyModuleAccess) => rota principal */
    public static function modules(): array
    {
        return [
            'Férias' => ['ferias', 'client.ferias.index'],
            'Tarefas' => ['tarefas', 'client.tarefas.index'],
            'RHID / Ponto' => ['rhid', 'client.rhid.compliance.index'],
            'Sugestões' => ['sugestoes', 'client.suggestions.index'],
            'Calendário estratégico' => ['calendario_estrategico', 'client.strategic-calendar.index'],
            'Denúncias' => ['denuncias', 'client.complaints.index'],
            'Desligamento' => ['desligamento', 'client.desligamento.index'],
            'Acompanhamento' => ['acompanhamento', 'client.acompanhamento.index'],
            'Feedbacks internos' => ['feedbacks', 'client.feedbacks.index'],
            'NR-1' => ['nr1', 'client.surveys.index'],
        ];
    }

    #[DataProvider('modules')]
    public function test_module_route_opens_only_when_the_module_is_on(string $module, string $route): void
    {
        $this->assertArrayHasKey($module, CompanyModuleAccess::MODULES);

        $this->actingAs($this->adminOf($this->companyWith([$module => true])))->get(route($route))->assertOk();

        $this->actingAs($this->adminOf($this->companyWith([$module => false])))->get(route($route))->assertForbidden();
    }

    /**
     * Comportamento atual, travado: Usuários do portal segue o NR-1 (Company::hasModuleEnabled, Usuarios =>
     * hasNr1Enabled). Desligar o NR-1 tira a gestão de usuários do portal.
     */
    public function test_users_screen_follows_the_nr1_module(): void
    {
        $this->actingAs($this->adminOf($this->companyWith(['nr1' => true])))->get(route('client.usuarios.index'))->assertOk();

        $this->actingAs($this->adminOf($this->companyWith(['nr1' => false])))->get(route('client.usuarios.index'))->assertForbidden();
    }

    /** Direcionamento Estratégico (metodologia): oculto no portal; as rotas estão comentadas, ligado ou não. */
    public function test_strategic_direction_has_no_portal_route_even_when_on(): void
    {
        $this->assertArrayHasKey('metodologia', CompanyModuleAccess::MODULES);
        $this->assertFalse(app('router')->has('client.metodologia.index'));

        $this->actingAs($this->adminOf($this->companyWith(['metodologia' => true])))->get('/client/metodologia')->assertNotFound();
    }

    /**
     * Empresa com todos os módulos ligados, menos os indicados.
     *
     * @param  array<string, bool>  $overrides
     */
    private function companyWith(array $overrides): Company
    {
        $columns = [];
        foreach (CompanyModuleAccess::MODULES as $key => $definition) {
            $columns[$definition['column']] = $overrides[$key] ?? true;
        }

        return Company::query()->create(['name' => 'Empresa '.uniqid(), 'is_active' => true, ...$columns]);
    }

    private function adminOf(Company $company): User
    {
        return User::factory()->companyAdmin($company->id)->create();
    }
}
