<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Banco único com separação por inquilino (decisão da gestão de 08/12/2026, PRD 2.7): toda tabela de dados ganha
 * `tenant_key` ('talents' | 'passeg'). Os dados existentes são todos da Talents (padrão 'talents'). O filtro e o
 * preenchimento ficam no trait App\Tenancy\BelongsToTenant. Ficam sem a coluna: as globais do sistema (modules,
 * survey_method_versions), as tabelas-ponte sem modelo (herdam pelos dois lados) e as de infraestrutura.
 *
 * Unicidades que eram globais passam a valer por inquilino (o mesmo e-mail, slug ou código pode existir nos dois
 * lados). Tokens públicos aleatórios continuam únicos no geral.
 */
return new class extends Migration
{
    /** @var list<string> lista congelada nesta migration */
    private const TABLES = [
        'action_plan_items',
        'action_plans',
        'admin_dashboard_settings',
        'admin_user_permissions',
        'ai_analyses',
        'ai_settings',
        'ai_usage_logs',
        'business_diagnostics',
        'client_evaluations',
        'commercial_commission_payments',
        'commercial_commission_refund_entries',
        'commercial_commission_refunds',
        'commercial_commissions',
        'commercial_contract_templates',
        'commercial_contracts',
        'commercial_processes',
        'commercial_products',
        'commercial_proposal_extra_commissions',
        'commercial_proposal_product_lines',
        'commercial_proposals',
        'commercial_sale_installments',
        'commercial_sales',
        'commercial_settings',
        'companies',
        'company_contact_events',
        'company_contacts',
        'company_employees',
        'company_internal_regulations',
        'company_methodology',
        'company_monthly_highlights',
        'company_notice_reads',
        'company_notices',
        'company_rhid_schedule_settings',
        'complaint_audit_logs',
        'complaint_messages',
        'complaints',
        'daily_quotes',
        'departments',
        'employee_leaves',
        'employment_cycle_events',
        'employment_cycles',
        'exit_interviews',
        'feedback_audit_logs',
        'feedback_evolution_reports',
        'feedback_recording_reports',
        'feedback_recordings',
        'feedback_session_answers',
        'feedback_session_signatures',
        'feedback_sessions',
        'feedback_template_questions',
        'feedback_template_sections',
        'feedback_template_versions',
        'feedback_templates',
        'finance_audit_logs',
        'finance_bank_accounts',
        'finance_bank_transfers',
        'finance_payables',
        'finance_payment_methods',
        'finance_receivables',
        'hiring_application_events',
        'hiring_applications',
        'hiring_assessments',
        'hiring_communications',
        'hiring_followup_invitations',
        'hiring_followup_milestones',
        'hiring_followup_responses',
        'hiring_process_comments',
        'hiring_process_stage_entries',
        'hiring_processes',
        'hiring_vacancies',
        'hiring_vacancy_stages',
        'interview_answers',
        'interview_questionnaire_questions',
        'interview_questionnaire_sections',
        'interview_questionnaires',
        'interviews',
        'landing_interest_submissions',
        'mail_settings',
        'meetings',
        'methodology_form_questions',
        'methodology_form_sections',
        'methodology_form_templates',
        'methodology_survey_answers',
        'methodology_survey_responses',
        'methodology_surveys',
        'mfa_audit_events',
        'nr1_opportunities',
        'nr1_opportunity_events',
        'nr1_orientation_videos',
        'nr1_service_matches',
        'nr1_trainings',
        'plans',
        'positions',
        'psychosocial_access_logs',
        'psychosocial_document_attachments',
        'psychosocial_document_validations',
        'psychosocial_document_versions',
        'psychosocial_documents',
        'psychosocial_internal_reviews',
        'psychosocial_measure_events',
        'psychosocial_measure_evidences',
        'psychosocial_measures',
        'psychosocial_pgr_integrations',
        'psychosocial_review_acknowledgements',
        'psychosocial_review_events',
        'psychosocial_review_rounds',
        'purpose_map_campaigns',
        'purpose_map_insights',
        'purpose_map_responses',
        'purpose_map_themes',
        'rhid_audit_logs',
        'rhid_espelho_batches',
        'rhid_espelho_days',
        'rhid_espelho_imports',
        'rhid_person_schedule_preferences',
        'solides_settings',
        'strategic_calendar_completions',
        'strategic_calendar_item_attachments',
        'strategic_calendar_items',
        'subscriptions',
        'survey_answers',
        'survey_audience_links',
        'survey_campaign_registrations',
        'survey_group_results',
        'survey_insights',
        'survey_instrument_versions',
        'survey_invitation_tokens',
        'survey_nr1_reports',
        'survey_responses',
        'survey_results',
        'survey_service_suggestions',
        'survey_template_questions',
        'survey_template_sections',
        'survey_templates',
        'surveys',
        'talent_candidate_attachments',
        'talent_candidate_audit_logs',
        'talent_candidates',
        'task_activity_logs',
        'task_attachments',
        'task_boards',
        'task_cards',
        'task_checklist_items',
        'task_checklists',
        'task_comments',
        'task_labels',
        'task_lists',
        'task_process_templates',
        'task_template_cards',
        'task_template_lists',
        'team_suggestions',
        'tenant_brand_settings',
        'user_mfa_credentials',
        'user_mfa_recovery_codes',
        'user_permissions',
        'user_workspaces',
        'users',
    ];

    /** Configurações de uma linha só: uma por inquilino. */
    private const SINGLETONS = [
        'admin_dashboard_settings',
        'ai_settings',
        'commercial_settings',
        'mail_settings',
        'solides_settings',
        'tenant_brand_settings',
    ];

    /** @var array<string, list<string>> unicidade global (colunas) → passa a ser (tenant_key, colunas) */
    private const PER_TENANT_UNIQUES = [
        'users' => ['email'],
        'companies' => ['portal_slug'],
        'plans' => ['slug'],
        'daily_quotes' => ['number'],
        'talent_candidates' => ['solides_id'],
        'commercial_proposals' => ['code'],
        'commercial_sales' => ['code'],
        'commercial_contracts' => ['code'],
        'commercial_products' => ['slug'],
        'commercial_contract_templates' => ['name'],
        'finance_payment_methods' => ['slug'],
        'task_process_templates' => ['slug'],
        'nr1_service_matches' => ['factor_label'],
        'psychosocial_review_rounds' => ['protocol'],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'tenant_key')) {
                continue;
            }
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                $blueprint->string('tenant_key', 20)->default('talents');
                if (in_array($table, self::SINGLETONS, true)) {
                    $blueprint->unique('tenant_key', self::indexName($table, 'tku'));
                } else {
                    $blueprint->index('tenant_key', self::indexName($table, 'tk'));
                }
            });
        }

        foreach (self::PER_TENANT_UNIQUES as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($table, $columns) {
                $blueprint->dropUnique($columns);
                $blueprint->unique(['tenant_key', ...$columns], self::indexName($table, 'tku_'.implode('_', $columns)));
            });
        }
    }

    public function down(): void
    {
        foreach (self::PER_TENANT_UNIQUES as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($table, $columns) {
                $blueprint->dropUnique(self::indexName($table, 'tku_'.implode('_', $columns)));
                $blueprint->unique($columns);
            });
        }

        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tenant_key')) {
                continue;
            }
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                if (in_array($table, self::SINGLETONS, true)) {
                    $blueprint->dropUnique(self::indexName($table, 'tku'));
                } else {
                    $blueprint->dropIndex(self::indexName($table, 'tk'));
                }
                $blueprint->dropColumn('tenant_key');
            });
        }
    }

    /** Nome curto e estável (limite de 63 caracteres do Postgres). */
    private static function indexName(string $table, string $suffix): string
    {
        $name = $table.'_'.$suffix;

        return strlen($name) <= 60 ? $name : substr($table, 0, 40).'_'.substr(md5($table), 0, 8).'_'.$suffix;
    }
};
