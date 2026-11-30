<?php

namespace App\Providers;

use App\Auth\NonExpiringDatabaseTokenRepository;
use App\Models\MailSetting;
use App\Models\PsychosocialDocumentVersion;
use App\Models\TaskBoard;
use App\Models\TaskCard;
use App\Models\TaskComment;
use App\Policies\PsychosocialDocumentVersionPolicy;
use App\Policies\TaskBoardPolicy;
use App\Policies\TaskCardPolicy;
use App\Policies\TaskCommentPolicy;
use App\Support\Landing\PublicPagesSsrGateway;
use Illuminate\Auth\Passwords\PasswordBrokerManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        // SSR do Inertia só nas páginas públicas (landing); o resto segue no navegador.
        $this->app->bind(InertiaSsrGateway::class, PublicPagesSsrGateway::class);

        $this->app->extend('auth.password', function (PasswordBrokerManager $manager, $app) {
            return new class($app) extends PasswordBrokerManager
            {
                protected function createTokenRepository(array $config)
                {
                    if (($config['repository'] ?? null) !== 'non_expiring') {
                        return parent::createTokenRepository($config);
                    }

                    $key = $this->app['config']['app.key'];
                    if (str_starts_with($key, 'base64:')) {
                        $key = base64_decode(substr($key, 7));
                    }

                    return new NonExpiringDatabaseTokenRepository(
                        $this->app['db']->connection($config['connection'] ?? null),
                        $this->app['hash'],
                        $config['table'],
                        $key,
                        expires: PHP_INT_MAX,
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
        Gate::policy(PsychosocialDocumentVersion::class, PsychosocialDocumentVersionPolicy::class);

        Vite::prefetch(concurrency: 3);

        try {
            MailSetting::applyToRuntimeConfig();
        } catch (\Throwable) {
            // DB indisponível (ex.: artisan sem driver) ou migration ainda não rodou
        }

        // Evita URLs quebradas (ex.: .../http:/) com Ziggy/Inertia atrás de Nginx/proxy:
        // url('/') e @routes devem usar APP_URL, não headers inconsistentes.
        $appUrl = config('app.url');
        if (is_string($appUrl) && $appUrl !== '') {
            URL::forceRootUrl(rtrim($appUrl, '/'));
        }
        if (is_string($appUrl) && str_starts_with($appUrl, 'https://')) {
            URL::forceScheme('https');
        }

        $this->configurePublicRouteRateLimiting();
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
