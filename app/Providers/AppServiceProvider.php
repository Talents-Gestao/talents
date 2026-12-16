<?php

namespace App\Providers;

use App\Auth\NonExpiringDatabaseTokenRepository;
use App\Auth\TenantDatabaseTokenRepository;
use App\Models\TaskBoard;
use App\Models\TaskCard;
use App\Models\TaskComment;
use App\Policies\TaskBoardPolicy;
use App\Policies\TaskCardPolicy;
use App\Policies\TaskCommentPolicy;
use App\Support\Landing\PublicPagesSsrGateway;
use App\Support\Mail\PasswordResetMessage;
use App\Support\Mail\VerifyEmailMessage;
use App\Tenancy\RecordTenantControllerDispatcher;
use App\Tenancy\TenantAuthorship;
use App\Tenancy\TenantAwareUrlGenerator;
use App\Tenancy\TenantBrand;
use App\Tenancy\TenantManager;
use App\Tenancy\TenantPresenceVerifier;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Auth\Passwords\PasswordBrokerManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationEnded;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Contracts\ControllerDispatcher;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Inertia\Ssr\Gateway as InertiaSsrGateway;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Inquilino: criado antes de tudo para guardar a configuração original (e-mail do .env).
        $this->app->singleton(TenantManager::class, fn ($app) => new TenantManager($app));
        $tenants = $this->app->make(TenantManager::class);
        $this->app->singleton(TenantAuthorship::class);

        // Ação do controller no inquilino do registro (Talents agindo sobre cliente da PASSEG; RecordTenantContext).
        $this->app->singleton(ControllerDispatcher::class, fn ($app) => new RecordTenantControllerDispatcher($app));

        // Regras exists/unique filtradas pelo inquilino corrente em toda tabela de dados. extend, e não singleton: o
        // ValidationServiceProvider é diferido e registraria o verificador dele por cima quando carregado.
        $this->app->extend('validation.presence', fn ($verifier, $app) => new TenantPresenceVerifier($app['db']));

        // Gerador de URLs que mantém o prefixo do inquilino em route(..., absolute: false).
        $this->app->singleton('url', function ($app) {
            $routes = $app['router']->getRoutes();
            $app->instance('routes', $routes);

            return new TenantAwareUrlGenerator(
                $routes,
                $app->rebinding('request', fn ($app, $request) => $app['url']->setRequest($request)),
                $app['config']['app.asset_url'],
            );
        });

        // Requisição real: decide o inquilino pelo caminho (/passeg/...) antes do boot, para que
        // banco, cache, sessão, disco, chave e SMTP já nasçam no contexto certo.
        if (! $this->app->runningInConsole() && $this->app->bound('request')) {
            $tenants->identify($this->app->make('request'));
        }

        // SSR do Inertia só nas páginas públicas (landing); o resto segue no navegador.
        $this->app->bind(InertiaSsrGateway::class, PublicPagesSsrGateway::class);

        $this->app->extend('auth.password', function (PasswordBrokerManager $manager, $app) {
            return new class($app) extends PasswordBrokerManager
            {
                // Tokens de senha por inquilino (mesmo e-mail nos dois lados); convites sem expiração.
                protected function createTokenRepository(array $config)
                {
                    $key = $this->app['config']['app.key'];
                    if (str_starts_with($key, 'base64:')) {
                        $key = base64_decode(substr($key, 7));
                    }

                    $nonExpiring = ($config['repository'] ?? null) === 'non_expiring';
                    $class = $nonExpiring ? NonExpiringDatabaseTokenRepository::class : TenantDatabaseTokenRepository::class;

                    return new $class(
                        $this->app['db']->connection($config['connection'] ?? null),
                        $this->app['hash'],
                        $config['table'],
                        $key,
                        expires: $nonExpiring ? PHP_INT_MAX : ($config['expire'] ?? 60) * 60,
                        throttle: $config['throttle'] ?? 0,
                    );
                }
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(TaskBoard::class, TaskBoardPolicy::class);
        Gate::policy(TaskCard::class, TaskCardPolicy::class);
        Gate::policy(TaskComment::class, TaskCommentPolicy::class);

        Vite::prefetch(concurrency: 3);

        // Marca do inquilino corrente (nome, logo, cores, site) para e-mails e documentos. Composer, e não
        // View::share: o valor é lido a cada renderização, no inquilino em que o e-mail ou PDF é gerado.
        View::composer(
            ['components.email.*', 'mail.*', 'reports.*', 'psychosocial.*', 'admin.contratacao.*', 'admin.entrevistas.*'],
            fn ($view) => $view->with('tenantBrand', TenantBrand::current() + [
                'palette' => TenantBrand::palette(),
                'doc' => TenantBrand::documentColors(),
                'email' => TenantBrand::email(),
            ]),
        );

        try {
            // SMTP do painel e, no inquilino, o remetente com o nome da marca dele.
            $this->app->make(TenantManager::class)->applyMailSettings();
        } catch (\Throwable) {
            // DB indisponível (ex.: artisan sem driver) ou migration ainda não rodou
        }

        // Evita URLs quebradas (ex.: .../http:/) com Ziggy/Inertia atrás de Nginx/proxy:
        // url('/') e @routes devem usar APP_URL, não headers inconsistentes.
        // No inquilino com prefixo, a raiz inclui o prefixo (https://.../passeg), também na fila e nos comandos.
        $appUrl = config('app.url');
        if (is_string($appUrl) && $appUrl !== '') {
            URL::forceRootUrl(app(TenantManager::class)->rootUrl());
        }
        if (is_string($appUrl) && str_starts_with($appUrl, 'https://')) {
            URL::forceScheme('https');
        }

        $this->configurePublicRouteRateLimiting();
        $this->configureTenantAwareQueue();

        // E-mails que vêm do framework saem no layout único (mesmos link, assunto e textos).
        ResetPassword::toMailUsing(fn (object $notifiable, string $token) => (new PasswordResetMessage($token))->message($notifiable));
        VerifyEmail::toMailUsing(fn (object $notifiable, string $url) => (new VerifyEmailMessage)->message($url));

        // Migrations: filtro por inquilino só nas tabelas que já têm tenant_key (backfills antigos numa instalação nova).
        // Autoria dos registros da PASSEG gravados pela equipe da Talents («Equipe Talents»; TenantAuthorship).
        Event::listen('eloquent.saving: *', function (string $event, array $payload): void {
            if (($payload[0] ?? null) instanceof Model) {
                $this->app->make(TenantAuthorship::class)->saving($payload[0]);
            }
        });
        Event::listen(MigrationsStarted::class, fn () => TenantManager::migrating(true));
        Event::listen(MigrationEnded::class, fn () => TenantManager::forgetColumnCache());
        Event::listen(MigrationsEnded::class, fn () => TenantManager::migrating(false));
    }

    /**
     * Todo job leva o inquilino de quem o despachou; o worker (um só para todos) troca o contexto (filtro de dados,
     * marca, SMTP, disco) antes de executar. Job sem o campo ou com inquilino desconhecido falha, em vez de rodar
     * no inquilino padrão (banco único: rodar no inquilino errado leria e gravaria dados do outro lado).
     */
    private function configureTenantAwareQueue(): void
    {
        Queue::createPayloadUsing(fn () => ['tenant' => app(TenantManager::class)->current()->key]);

        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $tenants = app(TenantManager::class);
            $key = $event->job->payload()['tenant'] ?? null;
            $tenant = is_string($key) ? $tenants->find($key) : null;
            if ($tenant === null) {
                throw new \RuntimeException('Job sem inquilino válido: '.(is_string($key) ? $key : '(ausente)'));
            }
            $tenants->switchTo($tenant);
        });
    }

    private function configurePublicRouteRateLimiting(): void
    {
        RateLimiter::for('public-survey-submit', function (Request $request) {
            $max = (int) config('public_rate_limits.survey_submit_per_minute', 30);
            $token = (string) $request->route('token', '');

            return Limit::perMinute(max(1, $max))->by($request->ip().':'.$token);
        });

        RateLimiter::for('public-client-evaluation-submit', function (Request $request) {
            $max = (int) config('public_rate_limits.survey_submit_per_minute', 30);
            $token = (string) $request->route('token', '');

            return Limit::perMinute(max(1, $max))->by($request->ip().':'.$token);
        });

        // Pesquisa pública do pós-contratação: mesmo limite da avaliação de cliente, por IP e token.
        RateLimiter::for('public-hiring-followup-submit', function (Request $request) {
            $max = (int) config('public_rate_limits.survey_submit_per_minute', 30);
            $token = (string) $request->route('token', '');

            return Limit::perMinute(max(1, $max))->by($request->ip().':'.$token);
        });

        RateLimiter::for('public-complaint-store', function (Request $request) {
            $max = (int) config('public_rate_limits.complaint_store_per_minute', 10);
            $token = (string) $request->route('token', '');

            return Limit::perMinute(max(1, $max))->by($request->ip().':'.$token);
        });

        RateLimiter::for('public-suggestion-store', function (Request $request) {
            $max = (int) config('public_rate_limits.suggestion_store_per_minute', 10);
            $token = (string) $request->route('token', '');

            return Limit::perMinute(max(1, $max))->by($request->ip().':'.$token);
        });

        RateLimiter::for('public-perception-store', function (Request $request) {
            $max = (int) config('public_rate_limits.perception_store_per_minute', 10);
            $token = (string) $request->route('token', '');

            return Limit::perMinute(max(1, $max))->by($request->ip().':'.$token);
        });

        RateLimiter::for('public-complaint-track-lookup', function (Request $request) {
            $max = (int) config('public_rate_limits.complaint_track_lookup_per_minute', 20);
            $token = (string) $request->route('token', '');

            return Limit::perMinute(max(1, $max))->by($request->ip().':'.$token);
        });

        RateLimiter::for('public-complaint-reporter-message', function (Request $request) {
            $max = (int) config('public_rate_limits.complaint_reporter_message_per_minute', 30);
            $token = (string) $request->route('token', '');

            return Limit::perMinute(max(1, $max))->by($request->ip().':'.$token);
        });

        RateLimiter::for('public-landing-interest', function (Request $request) {
            $max = (int) config('public_rate_limits.landing_interest_per_minute', 5);

            return Limit::perMinute(max(1, $max))->by($request->ip());
        });

        // Limita GETs de páginas públicas por token para dificultar enumeração de tokens.
        RateLimiter::for('public-token-page', function (Request $request) {
            $max = (int) config('public_rate_limits.token_page_per_minute', 60);

            return Limit::perMinute(max(1, $max))->by($request->ip());
        });
    }
}
