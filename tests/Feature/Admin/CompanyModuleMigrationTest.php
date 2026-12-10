<?php

namespace Tests\Feature\Admin;

use App\Models\Company;
use App\Support\Companies\CompanyModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Concerns\BuildsCompanyModules;
use Tests\TestCase;

/** Conversão dos módulos para sim ou não por empresa (PRD 2.4). */
class CompanyModuleMigrationTest extends TestCase
{
    use BuildsCompanyModules;
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_10_120000_add_explicit_module_access_to_companies.php';

    // ---- Migration --------------------------------------------------------------------------------------------------

    public function test_conversion_keeps_the_effective_state_of_every_company_and_rollback_restores(): void
    {
        $migration = require database_path(self::MIGRATION);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('companies', 'nr1_access'));

        $full = $this->plan(array_keys(CompanyModuleAccess::MODULES));
        $partial = $this->plan(['nr1', 'tarefas']);
        $companies = [
            'plano completo' => $this->company($full),
            'plano parcial' => $this->company($partial),
            'sem assinatura' => $this->company(null),
            'cancelada' => $this->company($full, status: 'cancelled'),
            // Forçado desligado com o módulo no plano e forçado ligado sem plano.
            'forçado desligado' => $this->company($full, ['tasks_access' => false, 'feedbacks_access' => false]),
            'forçado ligado' => $this->company(null, ['rhid_access' => true]),
        ];
        $before = array_map(fn (Company $company) => $this->effective($company), $companies);

        $migration->up();

        foreach ($companies as $name => $company) {
            $this->assertSame($before[$name], $this->effective($company), $name);
            foreach (CompanyModuleAccess::MODULES as $module) {
                $this->assertNotNull($company->fresh()->{$module['column']}, "{$name}: {$module['column']} sem valor");
            }
        }
        $this->assertFalse($companies['forçado desligado']->fresh()->tasks_access);
        $this->artisan('companies:check-module-access')->assertSuccessful();

        // Editado depois da conversão: o rollback mantém.
        $companies['plano parcial']->fresh()->update(['rhid_access' => true]);
        $this->artisan('companies:check-module-access')->assertFailed();

        $migration->down();
        $this->assertNull(DB::table('companies')->where('id', $companies['plano completo']->id)->value('tasks_access'));
        $this->assertSame(0, (int) DB::table('companies')->where('id', $companies['forçado desligado']->id)->value('tasks_access'));
        $this->assertSame(1, (int) DB::table('companies')->where('id', $companies['plano parcial']->id)->value('rhid_access'));

        $migration->up();
    }

    public function test_conversion_keeps_a_forced_enabled_module_checked_even_outside_the_plan(): void
    {
        $this->assertConversion(forced: true, plan: ['nr1'], expected: true);
    }

    public function test_conversion_keeps_a_forced_disabled_module_unchecked_even_inside_the_plan(): void
    {
        $this->assertConversion(forced: false, plan: array_keys(CompanyModuleAccess::MODULES), expected: false);
    }

    public function test_conversion_turns_follow_the_plan_into_the_effective_value(): void
    {
        $this->assertConversion(forced: null, plan: ['tarefas'], expected: fn (string $key) => in_array($key, ['tarefas', 'feedbacks'], true));
        $this->assertConversion(forced: null, plan: [], expected: fn (string $key) => $key === 'feedbacks');
    }

    /**
     * Converte uma empresa com o mesmo valor em todas as colunas que já existiam; as três novas seguem a assinatura.
     *
     * @param  list<string>  $plan
     */
    private function assertConversion(?bool $forced, array $plan, bool|\Closure $expected): void
    {
        $migration = require database_path(self::MIGRATION);
        $migration->down();
        $existing = array_diff_key(CompanyModuleAccess::MODULES, array_flip(['nr1', 'sugestoes', 'metodologia']));
        $attributes = array_fill_keys(array_column($existing, 'column'), $forced);
        $company = $this->company($this->plan($plan), $attributes);

        $migration->up();

        foreach ($existing as $key => $module) {
            $value = $expected instanceof \Closure ? $expected($key) : $expected;
            $this->assertSame($value, $company->fresh()->{$module['column']}, $key);
        }
    }

    public function test_conversion_aborts_without_changing_anything_when_the_state_would_differ(): void
    {
        $migration = require database_path(self::MIGRATION);
        $migration->down();
        $company = $this->company($this->plan(['tarefas']));
        // Simula uma gravação que não sai como calculada.
        DB::unprepared('CREATE TRIGGER adultera AFTER UPDATE ON companies BEGIN UPDATE companies SET tasks_access = 0 WHERE id = NEW.id; END');

        try {
            $migration->up();
            $this->fail('A conversão deveria abortar.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('abortada', $e->getMessage());
            $this->assertStringContainsString("empresa {$company->id}, tasks_access", $e->getMessage());
        }

        DB::unprepared('DROP TRIGGER adultera');
        $this->assertFalse(Schema::hasColumn('companies', 'nr1_access'), 'As colunas novas voltam junto.');
        $this->assertNull(DB::table('companies')->where('id', $company->id)->value('tasks_access'));
        $migration->up();
    }
}
