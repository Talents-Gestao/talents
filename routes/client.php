<?php

use App\Http\Controllers\Client\AcompanhamentoController;
use App\Http\Controllers\Client\ActionPlanController;
use App\Http\Controllers\Client\ActionPlanMeasureController;
use App\Http\Controllers\Client\ActionPlanQuoteController;
use App\Http\Controllers\Client\CampaignTrainingController;
use App\Http\Controllers\Client\ClientEvaluationController;
use App\Http\Controllers\Client\CompanyNoticeController as ClientCompanyNoticeController;
use App\Http\Controllers\Client\ComplaintController;
use App\Http\Controllers\Client\DashboardController as ClientDashboardController;
use App\Http\Controllers\Client\DepartmentController;
use App\Http\Controllers\Client\DocumentsController;
use App\Http\Controllers\Client\ExecutiveBriefController;
use App\Http\Controllers\Client\ExportController;
use App\Http\Controllers\Client\Feedback\FeedbackDashboardController;
use App\Http\Controllers\Client\Feedback\FeedbackEmployeeController;
use App\Http\Controllers\Client\Feedback\FeedbackRecordingAiController;
use App\Http\Controllers\Client\Feedback\FeedbackRecordingController;
use App\Http\Controllers\Client\Feedback\FeedbackSessionController;
use App\Http\Controllers\Client\Feedback\FeedbackTemplateController;
use App\Http\Controllers\Client\ImportController;
use App\Http\Controllers\Client\Leaves\EmployeeLeaveController;
use App\Http\Controllers\Client\Offboarding\ExitInterviewController;
use App\Http\Controllers\Client\PositionController;
use App\Http\Controllers\Client\PsychosocialDashboardController;
use App\Http\Controllers\Client\PsychosocialDocumentController;
use App\Http\Controllers\Client\PurposeMapCampaignController;
use App\Http\Controllers\Client\ReportController;
use App\Http\Controllers\Client\RhidApiController;
use App\Http\Controllers\Client\RhidComplianceController;
use App\Http\Controllers\Client\RhidSettingsController;
use App\Http\Controllers\Client\SolutionsController;
use App\Http\Controllers\Client\StrategicCalendarController as ClientStrategicCalendarController;
use App\Http\Controllers\Client\SuggestionController;
use App\Http\Controllers\Client\SurveyAudienceController;
use App\Http\Controllers\Client\SurveyController;
use App\Http\Controllers\Client\SurveyResultsController;
use App\Http\Controllers\Client\Tasks\BoardController as ClientTasksBoardController;
use App\Http\Controllers\Client\Tasks\BoardFavoriteController as ClientTasksBoardFavoriteController;
use App\Http\Controllers\Client\Tasks\CardAttachmentController as ClientTasksCardAttachmentController;
use App\Http\Controllers\Client\Tasks\CardChecklistItemController as ClientTasksCardChecklistItemController;
use App\Http\Controllers\Client\Tasks\CardCommentController as ClientTasksCardCommentController;
use App\Http\Controllers\Client\Tasks\CardController as ClientTasksCardController;
use App\Http\Controllers\Client\Tasks\CardMoveController as ClientTasksCardMoveController;
use App\Http\Controllers\Client\OwnerInviteController;
use App\Http\Controllers\Client\TeamInviteController;
use App\Http\Controllers\Client\UserController;
use App\Http\Controllers\Client\VozDoTimeController;
use App\Http\Controllers\NewsFeedController;
use App\Http\Controllers\Nr1\QuestionnaireController as Nr1QuestionnaireController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'company'])->prefix('client')->name('client.')->group(function () {
    Route::get('/dashboard', [ClientDashboardController::class, 'index'])->name('dashboard');

    // Card «Convide sua equipe» (boas-vindas, PRD 7.14): só company_admin, sempre a empresa do workspace ativo.
    Route::middleware('company_admin')->prefix('convide-sua-equipe')->name('team-invite.')->group(function () {
        Route::get('qr', [TeamInviteController::class, 'qr'])->name('qr');
        Route::post('liberar', [TeamInviteController::class, 'release'])->name('release');
        Route::post('desativar', [TeamInviteController::class, 'deactivate'])->name('deactivate');
        Route::post('regerar', [TeamInviteController::class, 'regenerate'])->name('regenerate');
    });

    // Card «Link do empresário» (jornada por link, PRD 7.14): só company_admin, sempre a empresa do workspace ativo.
    Route::middleware('company_admin')->prefix('link-do-empresario')->name('owner-invite.')->group(function () {
        Route::get('qr', [OwnerInviteController::class, 'qr'])->name('qr');
        Route::post('liberar', [OwnerInviteController::class, 'release'])->name('release');
        Route::post('desativar', [OwnerInviteController::class, 'deactivate'])->name('deactivate');
        Route::post('regerar', [OwnerInviteController::class, 'regenerate'])->name('regenerate');
    });

    Route::get('avisos', [ClientCompanyNoticeController::class, 'index'])->name('notices.index');
    Route::get('avisos/recentes', [ClientCompanyNoticeController::class, 'recent'])->name('notices.recent');
    Route::get('avisos/{notice}/abrir', [ClientCompanyNoticeController::class, 'open'])->name('notices.open');
    Route::post('avisos/{notice}/lido', [ClientCompanyNoticeController::class, 'markRead'])->name('notices.mark-read');
    Route::post('avisos/marcar-todos-lidos', [ClientCompanyNoticeController::class, 'markAllRead'])->name('notices.mark-all-read');
    Route::delete('avisos/{notice}', [ClientCompanyNoticeController::class, 'destroy'])->name('notices.destroy');
    Route::post('avisos/excluir-todos', [ClientCompanyNoticeController::class, 'destroyAll'])->name('notices.destroy-all');

    Route::get('noticias', NewsFeedController::class)->name('news.feed');

    Route::middleware(['company_admin', 'can.module:usuarios'])->group(function () {
        Route::resource('usuarios', UserController::class)->parameters(['usuarios' => 'user'])->except(['show']);
    });

    Route::middleware('company_admin')->group(function () {
        Route::get('avaliacoes', [ClientEvaluationController::class, 'index'])->name('avaliacoes.index');
        Route::get('avaliacoes/criar', [ClientEvaluationController::class, 'create'])->name('avaliacoes.create');
        Route::post('avaliacoes', [ClientEvaluationController::class, 'store'])->name('avaliacoes.store');
        Route::get('avaliacoes/{evaluation}', [ClientEvaluationController::class, 'show'])->name('avaliacoes.show');
        Route::post('avaliacoes/{evaluation}/email', [ClientEvaluationController::class, 'sendEmail'])->name('avaliacoes.email');
    });

    Route::middleware('can.module:departamentos_cargos')->group(function () {
        Route::resource('departments', DepartmentController::class)->except(['show']);
        Route::post('import/departments', [ImportController::class, 'departments'])->name('import.departments');
        Route::resource('positions', PositionController::class)->except(['show']);
    });

    Route::get('voz-do-time', [VozDoTimeController::class, 'index'])->name('voz-do-time.index');

    Route::middleware('can.module:pesquisas')->group(function () {
        Route::resource('surveys', SurveyController::class)->except(['destroy']);
        Route::get('surveys/{survey}/audiencias/{link}/qr', [SurveyAudienceController::class, 'qr'])->name('surveys.audiences.qr');
        // «Baixar questionário» (instrumento V11, 39 itens): só o Administrador da empresa, da própria empresa.
        Route::get('surveys/{survey}/questionario', [Nr1QuestionnaireController::class, 'client'])
            ->middleware('company_admin')->name('surveys.questionnaire');

        Route::get('mapa-proposito', [PurposeMapCampaignController::class, 'index'])->name('mapa-proposito.index');
        Route::get('mapa-proposito/resultados', [PurposeMapCampaignController::class, 'show'])->name('mapa-proposito.dashboard');
    });

    Route::middleware('can.module:pesquisas,edit')->group(function () {
        Route::post('surveys/{survey}/ai-analysis', [SurveyResultsController::class, 'generateAiAnalysis'])->middleware('survey.published')->name('surveys.ai-analysis');
        Route::post('surveys/{survey}/recalculate', [SurveyResultsController::class, 'recalculate'])->name('surveys.recalculate');
        Route::post('surveys/{survey}/audiencias', [SurveyAudienceController::class, 'store'])->name('surveys.audiences.store');
        Route::patch('surveys/{survey}/audiencias/{link}', [SurveyAudienceController::class, 'update'])->name('surveys.audiences.update');
        Route::post('surveys/{survey}/treinamentos/{modality}/{audience}/proposta', [CampaignTrainingController::class, 'requestProposal'])
            ->whereIn('modality', ['online', 'presencial'])->whereIn('audience', ['time', 'lideres'])->name('surveys.trainings.request');
        Route::post('mapa-proposito/analisar', [PurposeMapCampaignController::class, 'analyze'])->name('mapa-proposito.analyze');
    });

    // Soluções Talents: só depois de «Publicado»; pedir conversa exige edição em Pesquisas.
    Route::middleware(['can.module:pesquisas', 'survey.published'])->group(function () {
        Route::get('surveys/{survey}/solucoes', [SolutionsController::class, 'show'])->name('surveys.solutions');
    });
    Route::middleware(['can.module:pesquisas,edit', 'survey.published'])->group(function () {
        Route::post('surveys/{survey}/solucoes/{match}/conversa', [SolutionsController::class, 'requestConversation'])->whereNumber('match')->name('surveys.solutions.request');
        Route::post('surveys/{survey}/solucoes-sugeridas/{suggestion}/conversa', [SolutionsController::class, 'requestSuggestedService'])->whereNumber('suggestion')->name('surveys.service-suggestions.request');
    });

    Route::middleware(['can.module:planos_acao', 'survey.published'])->group(function () {
        Route::get('surveys/{survey}/action-plan/technical-opinion-file', [ActionPlanController::class, 'downloadTechnicalOpinionFile'])->name('surveys.action-plan.technical-opinion-file');
        Route::patch('action-plan-items/{item}', [ActionPlanController::class, 'updateItem'])->name('action-plan-items.update');
        Route::get('surveys/{survey}/plano-de-acao/{measure}/evidencias/{evidence}', [ActionPlanMeasureController::class, 'downloadEvidence'])
            ->whereNumber(['measure', 'evidence'])->name('surveys.measures.evidences.download');
    });

    // «Solicitar orçamento Talents» no Plano de ação: só depois de «Publicado» e com a ação `edit` do plano.
    Route::middleware(['can.module:planos_acao,edit', 'survey.published'])->group(function () {
        Route::post('surveys/{survey}/plano-de-acao/orcamento', [ActionPlanQuoteController::class, 'store'])->name('surveys.action-plan.quote');
    });

    // Plano de ação (Caderno §11): a empresa confirma, executa e mede só depois de "Publicado" e com a ação `edit`.
    Route::middleware(['can.module:planos_acao,edit', 'survey.published'])->prefix('surveys/{survey}/plano-de-acao/{measure}')->whereNumber('measure')->group(function () {
        Route::post('confirmar', [ActionPlanMeasureController::class, 'confirm'])->name('surveys.measures.confirm');
        Route::post('ajustar', [ActionPlanMeasureController::class, 'adjust'])->name('surveys.measures.adjust');
        Route::post('iniciar', [ActionPlanMeasureController::class, 'start'])->name('surveys.measures.start');
        Route::post('concluir', [ActionPlanMeasureController::class, 'complete'])->name('surveys.measures.complete');
        Route::post('replanejar', [ActionPlanMeasureController::class, 'replan'])->name('surveys.measures.replan');
        Route::post('evidencias', [ActionPlanMeasureController::class, 'storeEvidence'])->name('surveys.measures.evidences.store');
        Route::post('eficacia', [ActionPlanMeasureController::class, 'recordEffectiveness'])->name('surveys.measures.effectiveness');
    });

    Route::middleware(['can.module:relatorios', 'survey.published'])->group(function () {
        Route::get('surveys/{survey}/reports/executive', [ReportController::class, 'executive'])->name('surveys.reports.executive');
        Route::get('surveys/{survey}/reports/technical', [ReportController::class, 'technical'])->name('surveys.reports.technical');
        Route::get('surveys/{survey}/reports/referral', [ReportController::class, 'referral'])->name('surveys.reports.referral');
        Route::get('surveys/{survey}/reports/action-plan', [ReportController::class, 'actionPlan'])->name('surveys.reports.action-plan');
        Route::get('surveys/{survey}/export/json', [ExportController::class, 'json'])->name('surveys.export.json');
        Route::get('surveys/{survey}/export/csv', [ExportController::class, 'csv'])->name('surveys.export.csv');
        Route::get('surveys/{survey}/painel-psicossocial/export/csv', [PsychosocialDashboardController::class, 'exportCsv'])->name('surveys.psychosocial-dashboard.export.csv');
        Route::get('surveys/{survey}/painel-psicossocial/export/json', [PsychosocialDashboardController::class, 'exportJson'])->name('surveys.psychosocial-dashboard.export.json');
        Route::get('surveys/{survey}/painel-psicossocial/export/perguntas', [PsychosocialDashboardController::class, 'exportItemsCsv'])->name('surveys.psychosocial-dashboard.export.items');
        Route::get('surveys/{survey}/painel-psicossocial/imprimir', [PsychosocialDashboardController::class, 'print'])->name('surveys.psychosocial-dashboard.print');
        Route::get('surveys/{survey}/resumo-executivo/download', [ExecutiveBriefController::class, 'download'])->name('surveys.executive-brief.download');
        Route::get('surveys/{survey}/documentos', [DocumentsController::class, 'index'])->name('surveys.documents.index');
        Route::get('surveys/{survey}/documentos/{type}/download', [PsychosocialDocumentController::class, 'download'])
            ->whereIn('type', ['executive_brief', 'pgr_subsidy', 'technical_report'])
            ->name('surveys.psychosocial-documents.download');
    });

    Route::middleware(['can.module:relatorios,validate', 'survey.published'])->group(function () {
        // Campanha V11: ciência da publicação (uma por publicação) e integração ao PGR (campo separado, com evidência).
        Route::post('surveys/{survey}/documentos/ciencia', [DocumentsController::class, 'acknowledge'])->name('surveys.documents.acknowledge');
        Route::post('surveys/{survey}/documentos/integracao-pgr', [DocumentsController::class, 'confirmPgrIntegration'])->name('surveys.documents.pgr-integration');
    });

    Route::middleware(['strategic_calendar', 'can.module:calendario_estrategico'])->group(function () {
        Route::get('calendario-estrategico', [ClientStrategicCalendarController::class, 'index'])->name('strategic-calendar.index');
        Route::post('calendario-estrategico', [ClientStrategicCalendarController::class, 'store'])->name('strategic-calendar.store');
        Route::put('calendario-estrategico/{item}', [ClientStrategicCalendarController::class, 'update'])->name('strategic-calendar.update');
        Route::delete('calendario-estrategico/{item}', [ClientStrategicCalendarController::class, 'destroy'])->name('strategic-calendar.destroy');
        Route::patch('calendario-estrategico/{item}/conclusao', [ClientStrategicCalendarController::class, 'toggleCompletion'])
            ->name('strategic-calendar.toggle-completion');
        Route::patch('calendario-estrategico/tarefas/{card}/conclusao', [ClientStrategicCalendarController::class, 'toggleTaskCompletion'])
            ->name('strategic-calendar.toggle-task-completion');
        Route::get('calendario-estrategico/anexos/{attachment}/download', [ClientStrategicCalendarController::class, 'attachmentDownload'])
            ->name('strategic-calendar.attachment-download');
    });

    // Direcionamento Estratégico oculto no painel do cliente até o módulo estar pronto.
    // Route::middleware('can.module:metodologia')->prefix('metodologia')->name('metodologia.')->group(function () {
    //     Route::get('/', [ClientMethodologyController::class, 'index'])->name('index');
    //     Route::get('pesquisa-satisfacao/{survey}/results', [MethodologySurveyResultsController::class, 'show'])->name('pesquisa-satisfacao.results');
    //     Route::get('pesquisa-satisfacao/{survey}/export/csv', [MethodologySurveyResultsController::class, 'exportCsv'])->name('pesquisa-satisfacao.export.csv');
    //     Route::resource('pesquisa-satisfacao', MethodologySurveyController::class)
    //         ->parameters(['pesquisa-satisfacao' => 'survey']);
    // });

    Route::middleware('can.module:denuncias')->group(function () {
        Route::get('complaints', [ComplaintController::class, 'index'])->name('complaints.index');
        Route::get('complaints/{complaint}', [ComplaintController::class, 'show'])->name('complaints.show');
        Route::patch('complaints/{complaint}/status', [ComplaintController::class, 'updateStatus'])->name('complaints.status');
        Route::post('complaints/{complaint}/messages', [ComplaintController::class, 'storeMessage'])->name('complaints.messages.store');
    });

    Route::middleware('can.module:sugestoes')->prefix('sugestoes')->name('suggestions.')->group(function () {
        Route::get('/', [SuggestionController::class, 'index'])->name('index');
        Route::get('{suggestion}', [SuggestionController::class, 'show'])->name('show')->whereNumber('suggestion');
        Route::patch('{suggestion}/status', [SuggestionController::class, 'updateStatus'])->name('status')->whereNumber('suggestion');
    });

    Route::middleware('can.module:rhid')->prefix('rhid')->name('rhid.')->group(function () {
        Route::get('compliance', [RhidComplianceController::class, 'index'])->name('compliance.index');
        Route::get('collaborators/{person}', [RhidComplianceController::class, 'collaboratorShow'])
            ->name('collaborators.show')
            ->whereNumber('person');
        Route::get('settings', [RhidSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [RhidSettingsController::class, 'update'])->name('settings.update');
        Route::post('settings/test', [RhidSettingsController::class, 'test'])->name('settings.test');

        Route::prefix('api')->name('api.')->group(function () {
            Route::get('justification-types', [RhidApiController::class, 'justificationTypes'])->name('justification-types');
            Route::get('alert-types', [RhidApiController::class, 'alertTypes'])->name('alert-types');
            Route::post('justifications/list', [RhidApiController::class, 'listJustifications'])->name('justifications.list');
            Route::post('justifications', [RhidApiController::class, 'storeJustification'])->name('justifications.store');
            Route::post('justifications/mass', [RhidApiController::class, 'massJustification'])->name('justifications.mass');
            Route::delete('justifications/{id}', [RhidApiController::class, 'destroyJustification'])->name('justifications.destroy');
            Route::get('person-bank-hours', [RhidApiController::class, 'personBankHours'])->name('person-bank-hours');
            Route::get('person-bank-hours/all', [RhidApiController::class, 'allPersonBankHours'])->name('person-bank-hours.all');
            Route::get('people', [RhidApiController::class, 'listPeople'])->name('people.index');
            Route::get('people/{id}', [RhidApiController::class, 'showPerson'])->name('people.show')->whereNumber('id');
            Route::put('people/{id}/schedule-preference', [RhidApiController::class, 'updatePersonSchedulePreference'])
                ->name('people.schedule-preference.update')
                ->whereNumber('id');
            Route::post('people/schedule-preferences/batch', [RhidApiController::class, 'batchPersonSchedulePreferences'])
                ->name('people.schedule-preferences.batch');
            Route::get('departments', [RhidApiController::class, 'listDepartments'])->name('departments.index');
            Route::get('person-roles', [RhidApiController::class, 'listPersonRoles'])->name('person-roles.index');
            Route::post('person-shift/mass', [RhidApiController::class, 'massPersonShift'])->name('person-shift.mass');
            Route::post('reports/start', [RhidApiController::class, 'startReport'])->name('reports.start');
            Route::get('reports/status', [RhidApiController::class, 'reportStatus'])->name('reports.status');
            Route::get('reports/download', [RhidApiController::class, 'downloadReport'])->name('reports.download');
            Route::post('espelhos/store', [RhidApiController::class, 'storeEspelhoPdf'])->name('espelhos.store');
            Route::post('espelhos/batch', [RhidApiController::class, 'startEspelhoBatch'])->name('espelhos.batch.start');
            Route::get('espelhos/batch/{batch}', [RhidApiController::class, 'showEspelhoBatch'])->name('espelhos.batch.show')->whereNumber('batch');
            Route::get('espelhos/auto-import', [RhidApiController::class, 'autoImportStatus'])->name('espelhos.auto-import');
            Route::post('espelhos/auto-import', [RhidApiController::class, 'runAutoImport'])->name('espelhos.auto-import.run');
            Route::get('espelhos/imports', [RhidApiController::class, 'listEspelhoImports'])->name('espelhos.imports.index');
            Route::get('espelhos/imports/{import}', [RhidApiController::class, 'showEspelhoImport'])->name('espelhos.imports.show')->whereNumber('import');
            Route::post('espelhos/imports/{import}/reparse', [RhidApiController::class, 'reparseEspelhoImport'])->name('espelhos.imports.reparse')->whereNumber('import');
            Route::post('espelhos/imports/{import}/parse-sync', [RhidApiController::class, 'syncParseEspelhoImport'])->name('espelhos.imports.parse-sync')->whereNumber('import');
            Route::get('espelhos/imports/{import}/file', [RhidApiController::class, 'downloadEspelhoImportFile'])->name('espelhos.imports.file')->whereNumber('import');
            Route::get('espelhos/schedule-adherence', [RhidApiController::class, 'espelhoScheduleAdherence'])->name('espelhos.schedule-adherence');
            Route::get('espelhos/schedule-adherence/marks', [RhidApiController::class, 'espelhoScheduleAdherenceMarks'])->name('espelhos.schedule-adherence.marks');
            Route::get('espelhos/monthly-compliance', [RhidApiController::class, 'espelhoMonthlyCompliance'])->name('espelhos.monthly-compliance');
            Route::get('espelhos/monthly-compliance/detail', [RhidApiController::class, 'espelhoMonthlyComplianceDetail'])->name('espelhos.monthly-compliance.detail');
            Route::post('afd/export', [RhidApiController::class, 'exportAfd'])->name('afd.export');
            Route::get('last-punches', [RhidApiController::class, 'lastPunches'])->name('last-punches');
            Route::get('punch-schedule-settings', [RhidApiController::class, 'punchScheduleSettings'])->name('punch-schedule-settings.show');
            Route::put('punch-schedule-settings', [RhidApiController::class, 'updatePunchScheduleSettings'])->name('punch-schedule-settings.update');
            Route::get('devices', [RhidApiController::class, 'devices'])->name('devices.index');
            Route::post('devices', [RhidApiController::class, 'storeDevice'])->name('devices.store');
            Route::put('devices', [RhidApiController::class, 'updateDevice'])->name('devices.update');
            Route::get('devices/{id}', [RhidApiController::class, 'showDevice'])->name('devices.show');
            Route::delete('devices/{id}', [RhidApiController::class, 'destroyDevice'])->name('devices.destroy');
            Route::post('devices/{id}/id-cloud', [RhidApiController::class, 'enableIdCloud'])->name('devices.id-cloud');
            Route::post('sync/force-all', [RhidApiController::class, 'forceResyncAll'])->name('sync.force-all');
        });
    });

    Route::middleware('can.module:feedbacks')->prefix('feedbacks')->name('feedbacks.')->group(function () {
        Route::get('/', [FeedbackDashboardController::class, 'index'])->name('index');
        // Pessoa: cadastros duplicados e união (só quem administra) e Evolução (antes do resource, por causa de {employee}).
        Route::get('employees/duplicados', [FeedbackEmployeeController::class, 'duplicates'])->name('employees.duplicates');
        Route::get('employees/unir', [FeedbackEmployeeController::class, 'mergePreview'])->name('employees.merge.preview');
        Route::post('employees/unir', [FeedbackEmployeeController::class, 'merge'])->name('employees.merge');
        Route::post('employees/{employee}/evolucao', [FeedbackEmployeeController::class, 'evolution'])->name('employees.evolution');
        Route::resource('employees', FeedbackEmployeeController::class)->except(['destroy']);
        Route::delete('employees/{employee}', [FeedbackEmployeeController::class, 'destroy'])->name('employees.destroy');
        Route::get('sessions', [FeedbackSessionController::class, 'index'])->name('sessions.index');
        Route::get('sessions/create', [FeedbackSessionController::class, 'create'])->name('sessions.create');
        Route::post('sessions', [FeedbackSessionController::class, 'store'])->name('sessions.store');
        Route::get('sessions/{session}', [FeedbackSessionController::class, 'show'])->name('sessions.show');
        Route::get('sessions/{session}/edit', [FeedbackSessionController::class, 'edit'])->name('sessions.edit');
        Route::patch('sessions/{session}', [FeedbackSessionController::class, 'update'])->name('sessions.update');
        Route::delete('sessions/{session}', [FeedbackSessionController::class, 'destroy'])->name('sessions.destroy');
        Route::post('sessions/{session}/assinaturas', [FeedbackSessionController::class, 'sendSignatures'])->name('sessions.signatures');
        Route::patch('sessions/{session}/reabrir', [FeedbackSessionController::class, 'reopen'])->name('sessions.reopen');
        Route::get('sessions/{session}/versao', [FeedbackSessionController::class, 'versionPreview'])->name('sessions.version.preview');
        Route::patch('sessions/{session}/versao', [FeedbackSessionController::class, 'updateVersion'])->name('sessions.version.update');
        Route::get('sessions/{session}/pdf', [FeedbackSessionController::class, 'pdf'])->name('sessions.pdf');
        // Gravação (transcrição do Plaud): enviar, ver o original (só administrador) e excluir.
        Route::post('sessions/{session}/gravacao', [FeedbackRecordingController::class, 'store'])->name('sessions.recording.store');
        Route::get('sessions/{session}/gravacao/original', [FeedbackRecordingController::class, 'original'])->name('sessions.recording.original');
        Route::delete('sessions/{session}/gravacao', [FeedbackRecordingController::class, 'destroy'])->name('sessions.recording.destroy');
        // IA da gravação: falantes, processar, tentar de novo, relatório novo e edição da transcrição limpa.
        Route::get('sessions/{session}/gravacao/trechos', [FeedbackRecordingAiController::class, 'samples'])->name('sessions.recording.samples');
        Route::post('sessions/{session}/gravacao/falantes', [FeedbackRecordingAiController::class, 'speakers'])->name('sessions.recording.speakers');
        Route::post('sessions/{session}/gravacao/processar', [FeedbackRecordingAiController::class, 'process'])->name('sessions.recording.process');
        Route::post('sessions/{session}/gravacao/tentar-novamente', [FeedbackRecordingAiController::class, 'retry'])->name('sessions.recording.retry');
        Route::post('sessions/{session}/gravacao/relatorio', [FeedbackRecordingAiController::class, 'regenerateReport'])->name('sessions.recording.report');
        Route::put('sessions/{session}/gravacao/transcricao-limpa', [FeedbackRecordingAiController::class, 'updateClean'])->name('sessions.recording.clean');
        Route::post('sessions/{session}/gravacao/voltar', [FeedbackRecordingAiController::class, 'rewind'])->name('sessions.recording.rewind');
        // Modelos da própria empresa (só administrador; o controller recusa os demais).
        Route::post('templates/{template}/duplicar', [FeedbackTemplateController::class, 'duplicate'])->name('templates.duplicate');
        Route::patch('templates/{template}/arquivar', [FeedbackTemplateController::class, 'archive'])->name('templates.archive');
        Route::patch('templates/{template}/reativar', [FeedbackTemplateController::class, 'unarchive'])->name('templates.unarchive');
        Route::get('templates/{template}/exclusao', [FeedbackTemplateController::class, 'deletionImpact'])->name('templates.deletion');
        Route::resource('templates', FeedbackTemplateController::class)
            ->except(['show'])
            ->parameters(['templates' => 'template']);
    });

    Route::middleware(['company_admin', 'can.module:ferias'])->prefix('ferias')->name('ferias.')->group(function () {
        Route::get('/', [EmployeeLeaveController::class, 'index'])->name('index');
        Route::get('create', [EmployeeLeaveController::class, 'create'])->name('create');
        Route::post('/', [EmployeeLeaveController::class, 'store'])->name('store');
        Route::get('{leave}/edit', [EmployeeLeaveController::class, 'edit'])->name('edit');
        Route::put('{leave}', [EmployeeLeaveController::class, 'update'])->name('update');
        Route::delete('{leave}', [EmployeeLeaveController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('acompanhamento')->name('acompanhamento.')->group(function () {
        Route::get('/', [AcompanhamentoController::class, 'index'])
            ->middleware('can.module:acompanhamento')
            ->name('index');
        Route::post('/', [AcompanhamentoController::class, 'store'])
            ->middleware('can.module:acompanhamento,create')
            ->name('store');
        Route::post('reordenar', [AcompanhamentoController::class, 'reorder'])
            ->middleware('can.module:acompanhamento,edit')
            ->name('reorder');
        Route::patch('{hiringProcess}', [AcompanhamentoController::class, 'update'])
            ->middleware('can.module:acompanhamento,edit')
            ->name('update');
        Route::post('{hiringProcess}/avancar', [AcompanhamentoController::class, 'advance'])
            ->middleware('can.module:acompanhamento,edit')
            ->name('advance');
        Route::post('{hiringProcess}/recuar', [AcompanhamentoController::class, 'retreat'])
            ->middleware('can.module:acompanhamento,edit')
            ->name('retreat');
        Route::post('{hiringProcess}/observacoes', [AcompanhamentoController::class, 'storeComment'])
            ->middleware('can.module:acompanhamento,edit')
            ->name('comments.store');
        Route::delete('{hiringProcess}', [AcompanhamentoController::class, 'destroy'])
            ->middleware('can.module:acompanhamento,delete')
            ->name('destroy');
    });

    Route::middleware('can.module:desligamento')->prefix('desligamento')->name('desligamento.')->group(function () {
        Route::get('/', [ExitInterviewController::class, 'index'])->name('index');
        Route::get('create', [ExitInterviewController::class, 'create'])->name('create');
        Route::post('/', [ExitInterviewController::class, 'store'])->name('store');
        Route::get('{interview}', [ExitInterviewController::class, 'show'])->name('show');
        Route::get('{interview}/pdf', [ExitInterviewController::class, 'pdf'])->name('pdf');
        Route::post('{interview}/link', [ExitInterviewController::class, 'shareLink'])->name('link.store');
        Route::delete('{interview}/link', [ExitInterviewController::class, 'revokeLink'])->name('link.destroy');
        Route::get('{interview}/edit', [ExitInterviewController::class, 'edit'])->name('edit');
        Route::put('{interview}', [ExitInterviewController::class, 'update'])->name('update');
        Route::delete('{interview}', [ExitInterviewController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('can.module:tarefas')->prefix('tarefas')->name('tarefas.')->group(function () {
        Route::get('/', [ClientTasksBoardController::class, 'index'])->name('index');
        Route::patch('cards/{card}', [ClientTasksCardController::class, 'update'])->name('cards.update');
        Route::post('cards/{card}/mover', [ClientTasksCardMoveController::class, 'store'])->name('cards.move');
        Route::post('cards/{card}/comentarios', [ClientTasksCardCommentController::class, 'store'])->name('cards.comentarios.store');
        Route::post('checklists/{checklist}/itens', [ClientTasksCardChecklistItemController::class, 'store'])->name('checklists.itens.store');
        Route::patch('checklist-itens/{item}', [ClientTasksCardChecklistItemController::class, 'update'])->name('checklist-itens.update');
        Route::post('cards/{card}/anexos', [ClientTasksCardAttachmentController::class, 'store'])->name('cards.anexos.store');
        Route::delete('anexos/{attachment}', [ClientTasksCardAttachmentController::class, 'destroy'])->name('anexos.destroy');
        Route::post('{board}/favoritar', [ClientTasksBoardFavoriteController::class, 'store'])->name('favoritar')->whereNumber('board');
        Route::delete('{board}/favoritar', [ClientTasksBoardFavoriteController::class, 'destroy'])->name('desfavoritar')->whereNumber('board');
        Route::get('{board}', [ClientTasksBoardController::class, 'show'])->name('show')->whereNumber('board');
    });
});
