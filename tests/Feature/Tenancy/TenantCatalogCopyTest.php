<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\Company;
use App\Models\DailyQuote;
use App\Models\User;
use App\Support\MetamorfoseDailyQuote;
use App\Tenancy\TenantConsistency;
use App\Tenancy\TenantDb;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * `tenants:copy-catalogs` no banco único: copia os catálogos da Talents como linhas novas da PASSEG (só lê linhas
 * da Talents, só grava linhas da PASSEG), e daí em diante cada lado edita os seus sem afetar o outro.
 */
class TenantCatalogCopyTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private const DOCX_PATH = 'contract-templates/990001/modelo-teste-inquilino.docx';

    protected function tearDown(): void
    {
        Storage::disk('local')->delete(self::DOCX_PATH);
        $this->inPasseg(fn () => Storage::disk('local')->delete(self::DOCX_PATH));

        parent::tearDown();
    }

    /**
     * @return array{author: User, company: Company, plan: int, tasksModule: int, template: int, fork: int, feedback: int, version: int}
     */
    private function seedTalentsCatalogs(): array
    {
        $now = now();
        $author = User::factory()->talentsOwner()->create();
        $company = Company::query()->create(['name' => 'Cliente da Talents', 'is_active' => true]);

        $plan = DB::table('plans')->insertGetId([
            'name' => 'Plano NR-1', 'slug' => 'plano-nr1-teste', 'price_monthly_cents' => 0, 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $tasksModule = (int) DB::table('modules')->where('key', 'tarefas')->value('id');
        DB::table('module_plan')->insert(['plan_id' => $plan, 'module_id' => $tasksModule, 'created_at' => $now, 'updated_at' => $now]);

        $template = DB::table('survey_templates')->insertGetId([
            'title' => 'Instrumento base', 'is_active' => true, 'created_by' => $author->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $fork = DB::table('survey_templates')->insertGetId([
            'title' => 'Instrumento derivado', 'is_active' => true, 'forked_from_id' => $template, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $section = DB::table('survey_template_sections')->insertGetId([
            'survey_template_id' => $template, 'title' => 'Demandas', 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('survey_template_questions')->insert([
            'survey_template_section_id' => $section, 'body' => 'Tenho tempo para minhas tarefas.', 'reverse_score' => false,
            'sort_order' => 1, 'weight' => 1, 'response_scale' => 'likert_5', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $feedback = DB::table('feedback_templates')->insertGetId([
            'title' => 'Feedback padrão', 'is_default' => true, 'is_active' => true, 'version' => 1,
            'created_by' => $author->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $version = DB::table('feedback_template_versions')->insertGetId([
            'feedback_template_id' => $feedback, 'number' => 1, 'title' => 'Feedback padrão', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('feedback_templates')->where('id', $feedback)->update(['current_version_id' => $version]);
        DB::table('feedback_templates')->insert([
            'company_id' => $company->id, 'title' => 'Modelo só da empresa', 'is_default' => false, 'is_active' => true,
            'version' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);

        DB::table('strategic_calendar_items')->insert([
            ['title' => 'Dia do RH', 'kind' => 'date', 'occurs_on' => '2026-06-03', 'company_id' => null, 'source' => 'talents', 'created_by' => $author->id, 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Evento da empresa', 'kind' => 'date', 'occurs_on' => '2026-06-04', 'company_id' => $company->id, 'source' => 'company', 'created_by' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);

        Storage::disk('local')->put(self::DOCX_PATH, 'conteudo-do-modelo');
        DB::table('commercial_contract_templates')->insert([
            'name' => 'Contrato padrão', 'source_type' => 'docx', 'docx_path' => self::DOCX_PATH, 'is_active' => true,
            'created_by' => $author->id, 'updated_by' => $author->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        DB::table('finance_payment_methods')->insert([
            'name' => 'Cartão corporativo', 'slug' => 'cartao-corporativo-teste', 'is_active' => true, 'sort_order' => 9,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        DB::table('nr1_service_matches')->insert([
            'factor_label' => 'Sobrecarga de trabalho', 'service_name' => 'Programa de gestão de carga', 'eligible_services' => 'Consultoria',
            'consultative_text' => 'Texto consultivo.', 'confidence' => 'alta', 'active' => true, 'sort_order' => 1,
            'commercial_owner_id' => $author->id, 'reviewed_at' => $now, 'reviewed_by' => $author->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return compact('author', 'company', 'plan', 'tasksModule', 'template', 'fork', 'feedback', 'version');
    }

    /** @return array<string, int> linhas do inquilino corrente */
    private function counts(): array
    {
        return collect(['plans', 'nr1_service_matches', 'survey_templates', 'survey_template_questions', 'feedback_templates', 'strategic_calendar_items', 'commercial_contract_templates', 'finance_payment_methods', 'daily_quotes'])
            ->mapWithKeys(fn (string $table) => [$table => TenantDb::table($table)->count()])
            ->put('module_plan', DB::table('module_plan')->whereIn('plan_id', TenantDb::table('plans')->pluck('id'))->count())
            ->all();
    }

    public function test_copies_catalogs_into_passeg_without_touching_talents(): void
    {
        $seeded = $this->seedTalentsCatalogs();
        $talentsBefore = $this->counts();

        $this->artisan('tenants:copy-catalogs', ['tenant' => 'passeg'])->assertSuccessful();

        $this->assertSame($talentsBefore, $this->counts(), 'A cópia alterou as linhas da Talents.');
        $this->assertSame('conteudo-do-modelo', Storage::disk('local')->get(self::DOCX_PATH));

        $this->inPasseg(function () use ($seeded) {
            $this->assertSame(0, TenantDb::table('users')->count());
            $this->assertSame(0, TenantDb::table('companies')->count());

            // Linhas novas, com ids novos; modules é global e o vínculo segue o mesmo módulo.
            $plan = (int) TenantDb::table('plans')->where('slug', 'plano-nr1-teste')->value('id');
            $this->assertNotSame($seeded['plan'], $plan);
            $this->assertTrue(DB::table('module_plan')->where('plan_id', $plan)->where('module_id', $seeded['tasksModule'])->exists());

            $template = TenantDb::table('survey_templates')->where('title', 'Instrumento base')->first();
            $this->assertNotSame($seeded['template'], (int) $template->id);
            $this->assertNull($template->created_by);
            $this->assertSame((int) $template->id, (int) TenantDb::table('survey_templates')->where('title', 'Instrumento derivado')->value('forked_from_id'));
            $this->assertSame(1, TenantDb::table('survey_template_questions')->count());

            $this->assertSame(['Feedback padrão'], TenantDb::table('feedback_templates')->pluck('title')->all());
            $feedback = TenantDb::table('feedback_templates')->first();
            $this->assertSame(
                (int) TenantDb::table('feedback_template_versions')->where('feedback_template_id', $feedback->id)->value('id'),
                (int) $feedback->current_version_id,
            );
            $this->assertNotSame($seeded['version'], (int) $feedback->current_version_id);

            $this->assertSame(['Dia do RH'], TenantDb::table('strategic_calendar_items')->pluck('title')->all());
            $this->assertNull(TenantDb::table('strategic_calendar_items')->value('created_by'));

            $contract = TenantDb::table('commercial_contract_templates')->first();
            $this->assertNull($contract->created_by);
            $this->assertSame('conteudo-do-modelo', Storage::disk('local')->get(self::DOCX_PATH));

            $this->assertSame(1, TenantDb::table('finance_payment_methods')->where('slug', 'cartao-corporativo-teste')->count());
            $this->assertSame(52, TenantDb::table('daily_quotes')->count());

            // Fator → serviço copiado pelo fator, sem dono comercial nem revisão da Talents (o inquilino revisa).
            $match = TenantDb::table('nr1_service_matches')->where('factor_label', 'Sobrecarga de trabalho')->first();
            $this->assertNotNull($match);
            $this->assertSame('Programa de gestão de carga', $match->service_name);
            $this->assertNull($match->commercial_owner_id);
            $this->assertNull($match->reviewed_by);
            $this->assertNull($match->reviewed_at);
        });

        $this->assertSame([], TenantConsistency::mismatches());
    }

    public function test_second_run_does_not_duplicate_anything(): void
    {
        $this->seedTalentsCatalogs();

        $this->artisan('tenants:copy-catalogs', ['tenant' => 'passeg'])->assertSuccessful();
        $afterFirst = $this->inPasseg(fn () => $this->counts());

        $this->artisan('tenants:copy-catalogs', ['tenant' => 'passeg'])->assertSuccessful();
        $this->assertSame($afterFirst, $this->inPasseg(fn () => $this->counts()));
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->seedTalentsCatalogs();
        $passegBefore = $this->inPasseg(fn () => $this->counts());

        $this->artisan('tenants:copy-catalogs', ['tenant' => 'passeg', '--dry-run' => true])->assertSuccessful();

        $this->assertSame($passegBefore, $this->inPasseg(fn () => $this->counts()));
        $this->assertFalse($this->inPasseg(fn () => Storage::disk('local')->exists(self::DOCX_PATH)));
    }

    public function test_talents_never_receives_the_copy(): void
    {
        $this->artisan('tenants:copy-catalogs', ['tenant' => 'talents'])->assertExitCode(2);
        $this->artisan('tenants:copy-catalogs', ['tenant' => 'inexistente'])->assertExitCode(2);
    }

    public function test_daily_quotes_are_edited_independently_on_each_side(): void
    {
        $firstDay = Carbon::create(2026, 1, 1);
        $this->artisan('tenants:copy-catalogs', ['tenant' => 'passeg'])->assertSuccessful();

        $this->inPasseg(function () use ($firstDay) {
            DailyQuote::query()->where('number', 1)->firstOrFail()->update(['word' => 'Segurança']);
            $this->assertSame('Segurança', app(MetamorfoseDailyQuote::class)->forDate($firstDay)['word']);
        });

        $this->assertSame('Propósito', app(MetamorfoseDailyQuote::class)->forDate($firstDay)['word']);
        $this->assertSame('Propósito', DailyQuote::query()->where('number', 1)->value('word'));
    }
}
