<?php

use App\Http\Middleware\EnsureAdminPermission;
use App\Http\Middleware\EnsureCompanyAccess;
use App\Http\Middleware\EnsureCompanyAdmin;
use App\Http\Middleware\EnsureComplaintCompanySelected;
use App\Http\Middleware\EnsureDesligamentoCompanySelected;
use App\Http\Middleware\EnsureFeedbackCompanySelected;
use App\Http\Middleware\EnsureFeriasCompanySelected;
use App\Http\Middleware\EnsureModulePermission;
use App\Http\Middleware\EnsureStrategicCalendarAccess;
use App\Http\Middleware\EnsureSuggestionCompanySelected;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureSurveyPublished;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogInertiaRequestTiming;
use App\Jobs\RemindUpcomingTaskDueDatesJob;
use App\Tenancy\Middleware\ActAsRecordTenant;
use App\Tenancy\Middleware\EnsureUserBelongsToTenant;
use App\Tenancy\Middleware\IdentifyTenant;
use App\Tenancy\Middleware\OnlyInDefaultTenant;
use App\Tenancy\Middleware\RestrictTenantAdminModules;
use App\Tenancy\TenantManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')->group(base_path('routes/admin.php'));
            Route::middleware('web')->group(base_path('routes/client.php'));
            Route::middleware('web')->group(base_path('routes/survey.php'));
            Route::middleware('web')->group(base_path('routes/purpose-map.php'));
            Route::middleware('web')->group(base_path('routes/complaint.php'));
            Route::middleware('web')->group(base_path('routes/suggestion.php'));
            Route::middleware('web')->group(base_path('routes/perception.php'));
            Route::middleware('web')->group(base_path('routes/methodology.php'));
            Route::middleware('web')->group(base_path('routes/feedback.php'));
            Route::middleware('web')->group(base_path('routes/offboarding.php'));
            Route::middleware('web')->group(base_path('routes/client-evaluation.php'));
            Route::middleware('web')->group(base_path('routes/hiring-followup.php'));
            Route::group([], base_path('routes/nr1.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Traefik / proxy reverso (Coolify): HTTPS e IPs corretos
        $middleware->trustProxies(at: '*');

        // Inquilino pelo caminho (/passeg/...): antes de qualquer outro middleware.
        $middleware->prepend(IdentifyTenant::class);

        $middleware->web(prepend: [
            LogInertiaRequestTiming::class,
        ]);

        $middleware->web(append: [
            EnsureUserBelongsToTenant::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            // Talents agindo sobre registro de cliente da PASSEG: dados no inquilino da PASSEG (RecordTenantContext).
            ActAsRecordTenant::class,
        ]);
        // Depois do login e antes de resolver os parâmetros da rota (que precisam ser lidos no inquilino do registro).
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ActAsRecordTenant::class);

        $middleware->alias([
            'super_admin' => EnsureSuperAdmin::class,
            'survey.published' => EnsureSurveyPublished::class,
            'admin.can' => EnsureAdminPermission::class,
            'company' => EnsureCompanyAccess::class,
            'company_admin' => EnsureCompanyAdmin::class,
            'strategic_calendar' => EnsureStrategicCalendarAccess::class,
            'can.module' => EnsureModulePermission::class,
            'feedback.company' => EnsureFeedbackCompanySelected::class,
            'ferias.company' => EnsureFeriasCompanySelected::class,
            'desligamento.company' => EnsureDesligamentoCompanySelected::class,
            'complaints.company' => EnsureComplaintCompanySelected::class,
            'suggestions.company' => EnsureSuggestionCompanySelected::class,
            'tenant.landing' => OnlyInDefaultTenant::class,
            'tenant.modules' => RestrictTenantAdminModules::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Cada agendamento roda em todos os inquilinos (tenants:run troca o filtro de dados, o disco e o SMTP).
        $schedule->call(fn () => app(TenantManager::class)->each(function (): void {
            RemindUpcomingTaskDueDatesJob::dispatch();
        }))->name('tasks:remind-upcoming-due-dates')->dailyAt('08:00');
        $schedule->command('tenants:run', ['commercial:notify-overdue-installments'])->dailyAt('08:15');
        $schedule->command('tenants:run', ['rhid:import-closed-day'])
            ->dailyAt('00:30')
            ->timezone('America/Sao_Paulo');
        $schedule->command('tenants:run', ['dre:prune-imports'])->hourly();
        $schedule->command('tenants:run', ['nr1:generate-action-measures'])
            ->hourly()
            ->timezone('America/Sao_Paulo');
        // Acessos da empresa vinculada (PASSEG) → login no inquilino; só no inquilino padrão, idempotente.
        $schedule->command('tenants:provision-accesses')
            ->everyTenMinutes()
            ->withoutOverlapping();
    })
    ->create();
