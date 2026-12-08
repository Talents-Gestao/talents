<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Tenancy\TenantDb;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class WipeCompanyDataCommand extends Command
{
    protected $signature = 'app:wipe-company-data
        {--cnpj= : CNPJ da empresa (com ou sem máscara)}
        {--force : Pula a confirmação interativa}
        {--dry-run : Apenas mostra o que seria apagado, sem executar}';

    protected $description = 'Apaga TODOS os dados operacionais de uma empresa (pesquisas, denúncias, calendário estratégico, RHID, metodologia, etc.) mantendo apenas o cadastro em companies e os usuários (users).';

    public function handle(): int
    {
        $cnpjInput = (string) ($this->option('cnpj') ?? '');
        if ($cnpjInput === '') {
            $cnpjInput = (string) $this->ask('Informe o CNPJ da empresa (com ou sem máscara)');
        }

        $digits = preg_replace('/\D+/', '', $cnpjInput) ?? '';
        if (strlen($digits) !== 14) {
            $this->error('CNPJ inválido. Esperado 14 dígitos.');

            return self::INVALID;
        }

        $company = Company::query()
            ->where(function ($q) use ($digits) {
                $q->whereRaw("regexp_replace(coalesce(cnpj, ''), '\\D', '', 'g') = ?", [$digits]);
            })
            ->first();

        if (! $company) {
            $this->error("Nenhuma empresa encontrada com CNPJ {$cnpjInput}.");

            return self::FAILURE;
        }

        $companyId = (int) $company->id;

        $this->line('');
        $this->info('Empresa encontrada:');
        $this->table(
            ['ID', 'Nome', 'Razão social', 'CNPJ'],
            [[$company->id, (string) $company->name, (string) $company->legal_name, (string) $company->cnpj]]
        );

        $usersCount = TenantDb::table('users')->where('company_id', $companyId)->count();

        $counts = $this->collectCounts($companyId);

        $this->line('');
        $this->info('Resumo do que será MANTIDO:');
        $this->table(
            ['Tabela', 'Registros mantidos'],
            [
                ['companies (esta empresa)', 1],
                ['users (vinculados à empresa)', $usersCount],
            ]
        );

        $this->line('');
        $this->warn('Resumo do que será APAGADO:');
        $rows = [];
        foreach ($counts as $label => $n) {
            $rows[] = [$label, $n];
        }
        $this->table(['Item', 'Registros'], $rows);

        if ($this->option('dry-run')) {
            $this->line('');
            $this->info('[dry-run] Nada foi apagado.');

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            $this->line('');
            $this->warn('Esta ação é DESTRUTIVA e IRREVERSÍVEL. Os dados acima serão apagados.');
            $confirm = (string) $this->ask("Para confirmar, digite o CNPJ exatamente: {$company->cnpj}");
            if (trim($confirm) !== (string) $company->cnpj) {
                $this->error('Confirmação não confere. Operação cancelada.');

                return self::FAILURE;
            }
        }

        try {
            DB::transaction(function () use ($companyId) {
                $this->wipe($companyId);
            });
        } catch (Throwable $e) {
            $this->error('Falha ao apagar dados: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->line('');
        $this->info('Dados apagados com sucesso. Cadastro da empresa e usuários preservados.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, int>
     */
    private function collectCounts(int $companyId): array
    {
        $counts = [];

        $surveyIds = TenantDb::table('surveys')->where('company_id', $companyId)->pluck('id');
        $methSurveyIds = TenantDb::table('methodology_surveys')->where('company_id', $companyId)->pluck('id');
        $complaintIds = TenantDb::table('complaints')->where('company_id', $companyId)->pluck('id');
        $rhidImportIds = TenantDb::table('rhid_espelho_imports')->where('company_id', $companyId)->pluck('id');

        $counts['Pesquisas (surveys)'] = $surveyIds->count();
        if ($surveyIds->isNotEmpty()) {
            $responseIds = TenantDb::table('survey_responses')->whereIn('survey_id', $surveyIds)->pluck('id');
            $counts['  → respostas (survey_responses)'] = $responseIds->count();
            $counts['  → answers (survey_answers)'] = $responseIds->isNotEmpty()
                ? TenantDb::table('survey_answers')->whereIn('survey_response_id', $responseIds)->count()
                : 0;
            $counts['  → resultados (survey_results)'] = TenantDb::table('survey_results')->whereIn('survey_id', $surveyIds)->count();
            if (Schema::hasTable('survey_campaign_registrations')) {
                $counts['  → cadastro técnico (survey_campaign_registrations)'] = TenantDb::table('survey_campaign_registrations')
                    ->where('company_id', $companyId)
                    ->count();
            }
            if (Schema::hasTable('psychosocial_measures')) {
                $measureIds = TenantDb::table('psychosocial_measures')->where('company_id', $companyId)->pluck('id');
                $counts['  → medidas (psychosocial_measures)'] = $measureIds->count();
                $counts['  → histórico de medidas (psychosocial_measure_events)'] = $measureIds->isNotEmpty()
                    ? TenantDb::table('psychosocial_measure_events')->whereIn('measure_id', $measureIds)->count()
                    : 0;
            }
            if (Schema::hasTable('psychosocial_documents')) {
                $documentIds = TenantDb::table('psychosocial_documents')->where('company_id', $companyId)->pluck('id');
                $versionIds = $documentIds->isNotEmpty()
                    ? TenantDb::table('psychosocial_document_versions')->whereIn('document_id', $documentIds)->pluck('id')
                    : collect();
                $counts['  → documentos (psychosocial_documents)'] = $documentIds->count();
                $counts['  → versões de documento (psychosocial_document_versions)'] = $versionIds->count();
                $counts['  → validações de documento (psychosocial_document_validations)'] = $versionIds->isNotEmpty()
                    ? TenantDb::table('psychosocial_document_validations')->whereIn('version_id', $versionIds)->count()
                    : 0;
                $counts['  → anexos de documento (psychosocial_document_attachments)'] = $versionIds->isNotEmpty()
                    ? TenantDb::table('psychosocial_document_attachments')->whereIn('version_id', $versionIds)->count()
                    : 0;
            }
            $counts['  → insights (survey_insights)'] = TenantDb::table('survey_insights')->whereIn('survey_id', $surveyIds)->count();
            if (Schema::hasTable('ai_analyses')) {
                $counts['  → análises de IA (ai_analyses)'] = TenantDb::table('ai_analyses')->whereIn('survey_id', $surveyIds)->count();
            }
            $apIds = TenantDb::table('action_plans')->whereIn('survey_id', $surveyIds)->pluck('id');
            $counts['  → planos de ação (action_plans)'] = $apIds->count();
            $counts['  → itens de plano (action_plan_items)'] = $apIds->isNotEmpty()
                ? TenantDb::table('action_plan_items')->whereIn('action_plan_id', $apIds)->count()
                : 0;
        }

        if (Schema::hasTable('team_suggestions')) {
            $counts['Sugestões e dúvidas (team_suggestions)'] = TenantDb::table('team_suggestions')->where('company_id', $companyId)->count();
        }

        $counts['Denúncias (complaints)'] = $complaintIds->count();
        if ($complaintIds->isNotEmpty()) {
            $counts['  → mensagens (complaint_messages)'] = TenantDb::table('complaint_messages')->whereIn('complaint_id', $complaintIds)->count();
            $counts['  → audit logs (complaint_audit_logs)'] = TenantDb::table('complaint_audit_logs')->whereIn('complaint_id', $complaintIds)->count();
        }

        $counts['Pesquisas Direcionamento Estratégico (methodology_surveys)'] = $methSurveyIds->count();
        if ($methSurveyIds->isNotEmpty()) {
            $methRespIds = TenantDb::table('methodology_survey_responses')->whereIn('methodology_survey_id', $methSurveyIds)->pluck('id');
            $counts['  → respostas (methodology_survey_responses)'] = $methRespIds->count();
            $counts['  → answers (methodology_survey_answers)'] = $methRespIds->isNotEmpty()
                ? TenantDb::table('methodology_survey_answers')->whereIn('methodology_survey_response_id', $methRespIds)->count()
                : 0;
        }
        $counts['Vínculo direcionamento estratégico (company_methodology)'] = TenantDb::table('company_methodology')->where('company_id', $companyId)->count();
        $counts['Pivot company_methodology_form_template'] = TenantDb::table('company_methodology_form_template')->where('company_id', $companyId)->count();
        $counts['Pivot company_survey_template'] = TenantDb::table('company_survey_template')->where('company_id', $companyId)->count();

        $counts['Calendário estratégico (strategic_calendar_items)'] = TenantDb::table('strategic_calendar_items')->where('company_id', $companyId)->count();

        $counts['RHID — imports (rhid_espelho_imports)'] = $rhidImportIds->count();
        if ($rhidImportIds->isNotEmpty()) {
            $counts['  → dias (rhid_espelho_days)'] = TenantDb::table('rhid_espelho_days')->whereIn('import_id', $rhidImportIds)->count();
        }
        $counts['RHID — batches (rhid_espelho_batches)'] = TenantDb::table('rhid_espelho_batches')->where('company_id', $companyId)->count();
        $counts['RHID — audit logs (rhid_audit_logs)'] = TenantDb::table('rhid_audit_logs')->where('company_id', $companyId)->count();
        $counts['RHID — schedule settings (company_rhid_schedule_settings)'] = TenantDb::table('company_rhid_schedule_settings')->where('company_id', $companyId)->count();
        $counts['RHID — preferências por pessoa (rhid_person_schedule_preferences)'] = TenantDb::table('rhid_person_schedule_preferences')->where('company_id', $companyId)->count();

        $counts['Departamentos (departments)'] = TenantDb::table('departments')->where('company_id', $companyId)->count();
        $counts['Cargos (positions)'] = TenantDb::table('positions')->where('company_id', $companyId)->count();
        $counts['Assinaturas (subscriptions)'] = TenantDb::table('subscriptions')->where('company_id', $companyId)->count();

        return $counts;
    }

    private function wipe(int $companyId): void
    {
        if (Schema::hasTable('survey_campaign_registrations')) {
            TenantDb::table('survey_campaign_registrations')->where('company_id', $companyId)->delete();
        }

        if (Schema::hasTable('psychosocial_measures')) {
            $measureIds = TenantDb::table('psychosocial_measures')->where('company_id', $companyId)->pluck('id')->all();
            if (! empty($measureIds)) {
                TenantDb::table('psychosocial_measure_events')->whereIn('measure_id', $measureIds)->delete();
                TenantDb::table('psychosocial_measures')->whereIn('id', $measureIds)->delete();
            }
        }

        // Rodadas de revisão apontam para versões com FK restritiva: saem antes das versões.
        if (Schema::hasTable('psychosocial_review_rounds')) {
            $roundIds = TenantDb::table('psychosocial_review_rounds')->where('company_id', $companyId)->pluck('id')->all();
            if (! empty($roundIds)) {
                TenantDb::table('psychosocial_pgr_integrations')->whereIn('round_id', $roundIds)->delete();
                TenantDb::table('psychosocial_review_acknowledgements')->whereIn('round_id', $roundIds)->delete();
                TenantDb::table('psychosocial_review_events')->whereIn('round_id', $roundIds)->delete();
                TenantDb::table('psychosocial_review_rounds')->whereIn('id', $roundIds)->delete();
            }
        }

        // Só linhas de banco; os arquivos de PDF, comprovantes e anexos ficam no disco.
        if (Schema::hasTable('psychosocial_documents')) {
            $documentIds = TenantDb::table('psychosocial_documents')->where('company_id', $companyId)->pluck('id')->all();
            if (! empty($documentIds)) {
                $versionIds = TenantDb::table('psychosocial_document_versions')->whereIn('document_id', $documentIds)->pluck('id')->all();
                TenantDb::table('psychosocial_documents')->whereIn('id', $documentIds)->update(['current_version_id' => null]);
                if (! empty($versionIds)) {
                    // Tabelas da revisão externa (removida em 04/12/2026, dados preservados): só são limpas junto com a
                    // empresa nesta limpeza explícita, porque têm FK para as versões que saem aqui.
                    if (Schema::hasTable('document_shares')) {
                        $shareIds = TenantDb::table('document_shares')->whereIn('document_version_id', $versionIds)->pluck('id')->all();
                        TenantDb::table('document_share_reviews')->whereIn('document_share_id', $shareIds)->delete();
                        TenantDb::table('document_shares')->whereIn('id', $shareIds)->delete();
                    }
                    TenantDb::table('psychosocial_document_attachments')->whereIn('version_id', $versionIds)->delete();
                    TenantDb::table('psychosocial_document_validations')->whereIn('version_id', $versionIds)->delete();
                    TenantDb::table('psychosocial_document_versions')->whereIn('id', $versionIds)->where('kind', 'validated')->delete();
                    TenantDb::table('psychosocial_document_versions')->whereIn('id', $versionIds)->delete();
                }
                TenantDb::table('psychosocial_documents')->whereIn('id', $documentIds)->delete();
            }
        }

        $surveyIds = TenantDb::table('surveys')->where('company_id', $companyId)->pluck('id')->all();
        if (! empty($surveyIds)) {
            TenantDb::table('surveys')->whereIn('id', $surveyIds)->delete();
        }

        if (Schema::hasTable('team_suggestions')) {
            TenantDb::table('team_suggestions')->where('company_id', $companyId)->delete();
        }

        $complaintIds = TenantDb::table('complaints')->where('company_id', $companyId)->pluck('id')->all();
        if (! empty($complaintIds)) {
            TenantDb::table('complaints')->whereIn('id', $complaintIds)->delete();
        }

        $methIds = TenantDb::table('methodology_surveys')->where('company_id', $companyId)->pluck('id')->all();
        if (! empty($methIds)) {
            TenantDb::table('methodology_surveys')->whereIn('id', $methIds)->delete();
        }

        TenantDb::table('company_methodology')->where('company_id', $companyId)->delete();
        TenantDb::table('company_methodology_form_template')->where('company_id', $companyId)->delete();
        TenantDb::table('company_survey_template')->where('company_id', $companyId)->delete();

        TenantDb::table('strategic_calendar_items')->where('company_id', $companyId)->delete();

        TenantDb::table('rhid_espelho_imports')->where('company_id', $companyId)->delete();
        TenantDb::table('rhid_espelho_batches')->where('company_id', $companyId)->delete();
        TenantDb::table('rhid_audit_logs')->where('company_id', $companyId)->delete();
        TenantDb::table('company_rhid_schedule_settings')->where('company_id', $companyId)->delete();
        TenantDb::table('rhid_person_schedule_preferences')->where('company_id', $companyId)->delete();

        TenantDb::table('departments')->where('company_id', $companyId)->delete();
        TenantDb::table('positions')->where('company_id', $companyId)->delete();

        TenantDb::table('subscriptions')->where('company_id', $companyId)->delete();
    }
}
