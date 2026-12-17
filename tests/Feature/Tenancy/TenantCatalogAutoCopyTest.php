<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\Company;
use App\Models\Department;
use App\Models\Module;
use App\Models\Survey;
use App\Models\TenantAccessAuditLog;
use App\Models\User;
use App\Tenancy\TenantCatalogCopier;
use App\Tenancy\TenantDb;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Catálogos do NR-1 chegam sozinhos ao inquilino pela rotina agendada `tenants:provision-accesses`: uma vez,
 * idempotente, com ids novos e tenant_key do destino, sem dado de cliente, venda, financeiro ou Acesso, e com
 * registro na auditoria. Partindo da PASSEG vazia, dá para cadastrar uma empresa com plano NR-1 e criar campanha.
 */
class TenantCatalogAutoCopyTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    /** @return array{plan: int, template: int, video: int} */
    private function seedTalents(bool $withNr1Plan = true): array
    {
        $now = now();
        $plan = DB::table('plans')->insertGetId([
            'name' => 'Plano NR-1 Talents', 'slug' => 'plano-nr1-talents', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $moduleKey = $withNr1Plan ? Module::KEY_NR1 : 'tarefas';
        // modules é global e vem do TalentsSeeder (o banco de teste não o roda).
        $module = Module::query()->firstOrCreate(['key' => $moduleKey], ['name' => $moduleKey]);
        DB::table('module_plan')->insert([
            'plan_id' => $plan, 'module_id' => $module->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $template = DB::table('survey_templates')->insertGetId([
            'title' => 'Instrumento NR-1', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $section = DB::table('survey_template_sections')->insertGetId([
            'survey_template_id' => $template, 'title' => 'Demandas', 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('survey_template_questions')->insert([
            'survey_template_section_id' => $section, 'body' => 'Tenho tempo para minhas tarefas.', 'reverse_score' => false,
            'sort_order' => 1, 'weight' => 1, 'response_scale' => 'likert_5', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $video = DB::table('nr1_orientation_videos')->insertGetId([
            'title' => 'Boas-vindas à pesquisa', 'role' => 'intro', 'disk' => 'local', 'path' => 'nr1-videos/inexistente.mp4',
            'original_name' => 'boas-vindas.mp4', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);

        DB::table('nr1_service_matches')->insert([
            'factor_label' => 'Sobrecarga de trabalho', 'service_name' => 'Gestão de carga', 'eligible_services' => 'Consultoria',
            'consultative_text' => 'Texto consultivo.', 'confidence' => 'alta', 'active' => true, 'sort_order' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        // Dados que nunca vão: cliente, Acesso, venda/financeiro e catálogos fora do NR-1.
        Company::query()->create(['name' => 'Cliente da Talents', 'is_active' => true]);
        User::factory()->talentsOwner()->create();
        DB::table('finance_payment_methods')->insert([
            'name' => 'Cartão corporativo', 'slug' => 'cartao-corporativo-auto', 'is_active' => true, 'sort_order' => 9, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return compact('plan', 'template', 'video');
    }

    public function test_routine_copies_the_nr1_catalogs_once_with_new_ids_and_audit(): void
    {
        $seeded = $this->seedTalents();
        $this->inPasseg(fn () => $this->assertSame(0, TenantDb::table('plans')->count()));

        $this->artisan('tenants:provision-accesses')->assertSuccessful();

        $this->inPasseg(function () use ($seeded) {
            $plan = TenantDb::table('plans')->sole();
            $this->assertNotSame($seeded['plan'], (int) $plan->id);
            $this->assertSame('passeg', $plan->tenant_key);
            $this->assertSame(
                [Module::KEY_NR1],
                DB::table('module_plan')->join('modules', 'modules.id', '=', 'module_plan.module_id')->where('plan_id', $plan->id)->pluck('modules.key')->all(),
            );

            $template = TenantDb::table('survey_templates')->sole();
            $this->assertNotSame($seeded['template'], (int) $template->id);
            $this->assertSame(1, TenantDb::table('survey_template_sections')->where('survey_template_id', $template->id)->count());
            $this->assertSame(1, TenantDb::table('survey_template_questions')->count());
            $this->assertSame(1, TenantDb::table('nr1_orientation_videos')->count());
            $this->assertNotSame($seeded['video'], (int) TenantDb::table('nr1_orientation_videos')->value('id'));
            $this->assertGreaterThan(0, TenantDb::table('nr1_service_matches')->where('factor_label', 'Sobrecarga de trabalho')->count());

            // Nada de cliente, Acesso, financeiro nem catálogos de fora do NR-1.
            $this->assertSame(0, TenantDb::table('companies')->count());
            $this->assertSame(0, TenantDb::table('users')->count());
            $this->assertSame(0, TenantDb::table('finance_payment_methods')->count());
            $this->assertSame(0, TenantDb::table('feedback_templates')->count());
        });

        $audit = TenantAccessAuditLog::query()->where('action', TenantAccessAuditLog::ACTION_CATALOGS_COPIED)->sole();
        $this->assertSame('passeg', $audit->target_tenant);
        $this->assertFalse($audit->details['nr1_plan']['created']);
        $this->assertContains('survey_templates', array_column($audit->details['tables'], 'table'));

        // De novo: não duplica nem registra outra vez.
        $this->artisan('tenants:provision-accesses')->assertSuccessful();
        app(TenantCatalogCopier::class)->copy(app(TenantManager::class)->find('passeg'), TenantCatalogCopier::AUTOMATIC_TABLES);
        $this->inPasseg(function () {
            $this->assertSame(1, TenantDb::table('plans')->count());
            $this->assertSame(1, TenantDb::table('survey_templates')->count());
            $this->assertSame(1, TenantDb::table('nr1_orientation_videos')->count());
            $this->assertSame(1, TenantDb::table('nr1_service_matches')->where('factor_label', 'Sobrecarga de trabalho')->count());
        });
        // Mesmas regras de soluções dos dois lados (as semeadas na Talents também foram).
        $this->assertSame(TenantDb::table('nr1_service_matches')->count(), $this->inPasseg(fn () => TenantDb::table('nr1_service_matches')->count()));
        $this->assertSame(1, TenantAccessAuditLog::query()->where('action', TenantAccessAuditLog::ACTION_CATALOGS_COPIED)->count());

        // A Talents não muda.
        $this->assertSame(1, TenantDb::table('plans')->count());
        $this->assertSame($seeded['plan'], (int) TenantDb::table('plans')->value('id'));
    }

    public function test_without_an_nr1_plan_in_talents_the_tenant_gets_one(): void
    {
        $this->seedTalents(withNr1Plan: false);

        $this->artisan('tenants:provision-accesses')->assertSuccessful();

        $this->inPasseg(function () {
            $nr1 = TenantDb::table('plans')->where('name', TenantCatalogCopier::NR1_PLAN_NAME)->sole();
            $this->assertSame(
                [Module::KEY_NR1],
                DB::table('module_plan')->join('modules', 'modules.id', '=', 'module_plan.module_id')->where('plan_id', $nr1->id)->pluck('modules.key')->all(),
            );
            $this->assertSame(2, TenantDb::table('plans')->count());
        });
        $this->assertTrue(TenantAccessAuditLog::query()->where('action', TenantAccessAuditLog::ACTION_CATALOGS_COPIED)->sole()->details['nr1_plan']['created']);
    }

    public function test_from_an_empty_passeg_a_company_with_the_nr1_plan_can_create_a_campaign(): void
    {
        Queue::fake();
        Mail::fake();
        $this->seedTalents();
        $this->artisan('tenants:provision-accesses')->assertSuccessful();

        [$owner, $planId, $templateId] = $this->inPasseg(fn () => [
            User::factory()->talentsOwner()->create(),
            (int) TenantDb::table('plans')->value('id'),
            (int) TenantDb::table('survey_templates')->value('id'),
        ]);

        // Cadastro da empresa com o plano NR-1 e o modelo em «Mapeamentos disponíveis».
        $this->actingAs($owner)->post('/passeg/admin/companies', [
            'name' => 'Cliente PASSEG', 'contact_email' => 'gestora@cliente-passeg.test', 'is_active' => true, 'plan_id' => $planId,
        ])->assertSessionHasNoErrors();
        $company = $this->inPasseg(fn () => Company::query()->where('name', 'Cliente PASSEG')->sole());
        $this->actingAs($owner)->post("/passeg/admin/companies/{$company->id}/templates/{$templateId}")->assertSessionHasNoErrors();
        $this->assertTrue($this->inPasseg(fn () => $company->fresh()->subscriptionHasModuleKey(Module::KEY_NR1)));

        // Campanha criada pela empresa (exige ao menos um setor cadastrado); aparece em «Pesquisas e parecer» da ficha.
        $admin = $this->inPasseg(fn () => User::query()->where('email', 'gestora@cliente-passeg.test')->sole());
        $this->inPasseg(fn () => Department::query()->create(['company_id' => $company->id, 'name' => 'Operação']));
        $this->actingAs($admin)->post('/passeg/client/surveys', [
            'survey_template_id' => $templateId, 'title' => 'Campanha PASSEG', 'status' => 'active', 'min_group_size' => 5,
        ])->assertRedirect();

        $survey = $this->inPasseg(fn () => Survey::query()->where('title', 'Campanha PASSEG')->sole());
        $this->assertSame('passeg', $survey->tenant_key);
        $this->actingAs($owner)->get("/passeg/admin/companies/{$company->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('company.surveys', fn ($surveys) => collect($surveys)->pluck('title')->contains('Campanha PASSEG')));
    }
}
