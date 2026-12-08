<?php

declare(strict_types=1);

namespace App\Tenancy;

/**
 * Catálogos que um inquilino novo recebe como cópia dos da Talents (`tenants:copy-catalogs`), na ordem
 * de gravação (pais antes dos filhos). No banco único a cópia são linhas novas com o `tenant_key` do destino e ids
 * novos; depois da cópia, cada inquilino edita os seus. Tabelas globais (modules, survey_method_versions) não
 * são copiadas.
 *
 * Chaves de cada tabela:
 * - `where_null`: só linhas globais (ex.: modelo de feedback sem empresa).
 * - `parents`: coluna → tabela pai obrigatória; só entram linhas cujo pai foi copiado, com o id traduzido.
 * - `optional_parents`: idem, mas o pai pode ser nulo.
 * - `match_by`: chave natural; a linha que já existe no destino é reaproveitada (só o id é mapeado) e as que
 *   faltam são incluídas.
 * - `nullify`: autoria e vínculos com empresa/usuário da Talents, que não existem no inquilino.
 * - `deferred`: auto-referência ou ciclo (coluna → tabela alvo), gravada depois que todas as linhas existem.
 * - `files`: coluna do caminho → disco (`column:<coluna>` quando o disco está na própria linha).
 */
final class TenantCatalogs
{
    /**
     * @return array<string, array{
     *     where_null?: list<string>,
     *     parents?: array<string, string>,
     *     optional_parents?: array<string, string>,
     *     match_by?: string,
     *     nullify?: list<string>,
     *     deferred?: array<string, string>,
     *     files?: array<string, string>,
     * }>
     */
    public static function tables(): array
    {
        return [
            'plans' => [],
            // modules e survey_method_versions são globais (sem tenant_key): o module_id segue o mesmo.
            'module_plan' => ['parents' => ['plan_id' => 'plans']],

            'survey_templates' => [
                'nullify' => ['created_by'],
                'deferred' => ['forked_from_id' => 'survey_templates'],
            ],
            'survey_template_sections' => ['parents' => ['survey_template_id' => 'survey_templates']],
            'survey_template_questions' => ['parents' => ['survey_template_section_id' => 'survey_template_sections']],
            'survey_instrument_versions' => [
                'optional_parents' => ['survey_template_id' => 'survey_templates'],
                'nullify' => ['polarity_audit_accepted_by'],
            ],

            'methodology_form_templates' => ['nullify' => ['created_by']],
            'methodology_form_sections' => ['parents' => ['methodology_form_template_id' => 'methodology_form_templates']],
            'methodology_form_questions' => ['parents' => ['methodology_form_section_id' => 'methodology_form_sections']],

            'feedback_templates' => [
                'where_null' => ['company_id', 'deleted_at'],
                'nullify' => ['created_by', 'converted_from_company_id', 'archived_by_user_id'],
                'deferred' => ['current_version_id' => 'feedback_template_versions'],
            ],
            'feedback_template_versions' => [
                'parents' => ['feedback_template_id' => 'feedback_templates'],
                'nullify' => ['created_by'],
            ],
            'feedback_template_sections' => [
                'parents' => ['feedback_template_id' => 'feedback_templates'],
                'optional_parents' => ['feedback_template_version_id' => 'feedback_template_versions'],
            ],
            'feedback_template_questions' => ['parents' => ['feedback_template_section_id' => 'feedback_template_sections']],

            'interview_questionnaires' => [
                'nullify' => ['created_by'],
                'deferred' => ['parent_id' => 'interview_questionnaires'],
            ],
            'interview_questionnaire_sections' => ['parents' => ['questionnaire_id' => 'interview_questionnaires']],
            'interview_questionnaire_questions' => ['parents' => ['section_id' => 'interview_questionnaire_sections']],

            'strategic_calendar_items' => [
                'where_null' => ['company_id'],
                'nullify' => ['created_by'],
            ],
            'strategic_calendar_item_attachments' => [
                'parents' => ['strategic_calendar_item_id' => 'strategic_calendar_items'],
                'nullify' => ['uploaded_by_user_id'],
                'files' => ['path' => 'column:disk'],
            ],

            'commercial_products' => [],
            'commercial_contract_templates' => [
                'nullify' => ['created_by', 'updated_by'],
                'files' => ['docx_path' => 'local'],
            ],
            'commercial_processes' => [
                'nullify' => ['updated_by'],
                'files' => ['file_path' => 'local'],
            ],

            'task_process_templates' => [],
            'task_template_lists' => ['parents' => ['process_template_id' => 'task_process_templates']],
            'task_template_cards' => ['parents' => ['template_list_id' => 'task_template_lists']],

            'nr1_orientation_videos' => ['files' => ['path' => 'column:disk']],
            // Fator NR-1 → serviço: casado pelo fator; dono comercial e revisão da Talents não valem no inquilino
            // (sem revisão, a regra só aparece em Soluções depois que o inquilino revisar).
            'nr1_service_matches' => [
                'match_by' => 'factor_label',
                'nullify' => ['commercial_owner_id', 'reviewed_by', 'reviewed_at'],
            ],
            'finance_payment_methods' => ['match_by' => 'slug'],
            'daily_quotes' => ['match_by' => 'number'],
        ];
    }
}
