<?php

namespace App\Tenancy;

use App\Models\MailSetting;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/**
 * Contexto do inquilino corrente. Trocar o inquilino reconfigura, no processo atual, tudo o que
 * separa um inquilino do outro: conexão de banco padrão, prefixo de cache (e da sessão no Redis),
 * cookie de sessão (nome e path), raiz dos discos local e público, chave de criptografia (derivada
 * da APP_KEY, para que um cookie de um lado não decifre no outro), raiz das URLs geradas e SMTP.
 *
 * Na requisição HTTP o inquilino é decidido pelo primeiro segmento do caminho (/passeg/...) antes
 * de qualquer serviço ser usado; na fila, pelo campo "tenant" do payload do job; nos comandos, por
 * {@see run()} (tenants:run, tenants:migrate...).
 */
class TenantManager
{
    public const REQUEST_ATTRIBUTE = 'tenant';

    private ?Tenant $current = null;

    /** @var array<string, mixed>|null configuração do inquilino padrão, capturada antes da primeira troca */
    private ?array $baseline = null;

    /** @var array<string, mixed> configuração de e-mail do .env, antes do SMTP gravado no banco */
    private array $baseMail;

    /** @var array<string, Tenant>|null */
    private ?array $tenants = null;

    public function __construct(private readonly Application $app)
    {
        $this->baseMail = (array) $app['config']->get('mail', []);
    }

    /** @return array<string, Tenant> */
    public function all(): array
    {
        if ($this->tenants !== null) {
            return $this->tenants;
        }

        $config = $this->app['config'];
        $defaultKey = (string) $config->get('tenants.default', 'talents');
        $tenants = [];
        foreach ((array) $config->get('tenants.tenants', []) as $key => $tenantConfig) {
            $tenants[(string) $key] = Tenant::fromConfig((string) $key, (array) $tenantConfig, (string) $key === $defaultKey);
        }

        if (! isset($tenants[$defaultKey])) {
            $tenants[$defaultKey] = Tenant::fromConfig($defaultKey, [], true);
        }

        return $this->tenants = $tenants;
    }

    public function find(string $key): ?Tenant
    {
        return $this->all()[$key] ?? null;
    }

    public function findOrFail(string $key): Tenant
    {
        return $this->find($key) ?? throw new InvalidArgumentException("Inquilino desconhecido: {$key}");
    }

    public function default(): Tenant
    {
        foreach ($this->all() as $tenant) {
            if ($tenant->isDefault) {
                return $tenant;
            }
        }

        throw new InvalidArgumentException('Nenhum inquilino padrão configurado.');
    }

    public function current(): Tenant
    {
        return $this->current ?? $this->default();
    }

    /** Chave do inquilino corrente (filtro e preenchimento de `tenant_key`). */
    public static function currentKey(): string
    {
        return app(self::class)->current()->key;
    }

    /** @return list<Tenant> inquilinos além do padrão */
    public function others(): array
    {
        return array_values(array_filter($this->all(), fn (Tenant $t) => ! $t->isDefault));
    }

    /** Inquilino dono do caminho (primeiro segmento), ou null quando o caminho é da raiz (padrão). */
    public function forPath(string $path): ?Tenant
    {
        $segment = explode('/', ltrim($path, '/'), 2)[0];
        if ($segment === '') {
            return null;
        }

        foreach ($this->others() as $tenant) {
            if ($tenant->path !== null && strcasecmp($tenant->path, $segment) === 0) {
                return $tenant;
            }
        }

        return null;
    }

    /**
     * Decide o inquilino da requisição. Para um inquilino com prefixo, a requisição passa a ter o
     * prefixo como base path (como uma aplicação instalada em /passeg): o roteador vê /admin/...,
     * e url(), route() e o Ziggy geram /passeg/admin/.... Idempotente.
     */
    public function identify(Request $request): Tenant
    {
        $marked = $request->attributes->get(self::REQUEST_ATTRIBUTE);
        if ($marked instanceof Tenant) {
            $this->switchTo($marked);

            return $marked;
        }

        $tenant = $request->getBaseUrl() === '' ? $this->forPath($request->getPathInfo()) : null;

        if ($tenant !== null) {
            $this->mountUnderBasePath($request, $tenant);
        } else {
            $tenant = $this->default();
        }

        $request->attributes->set(self::REQUEST_ATTRIBUTE, $tenant);
        $this->switchTo($tenant);

        return $tenant;
    }

    /**
     * Executa $callback no contexto do inquilino e volta ao contexto anterior.
     *
     * @template T
     *
     * @param  Closure(Tenant): T  $callback
     * @return T
     */
    public function run(Tenant|string $tenant, Closure $callback): mixed
    {
        $tenant = is_string($tenant) ? $this->findOrFail($tenant) : $tenant;
        $previous = $this->current();
        $this->switchTo($tenant);

        try {
            return $callback($tenant);
        } finally {
            $this->switchTo($previous);
        }
    }

    /**
     * @param  Closure(Tenant): void  $callback
     */
    public function each(Closure $callback): void
    {
        foreach ($this->all() as $tenant) {
            $this->run($tenant, $callback);
        }
    }

    /**
     * Como {@see each()}, pulando (com aviso no log) o inquilino cujo banco ainda não existe ou não
     * foi migrado: um inquilino ainda não provisionado não derruba o agendamento dos outros.
     *
     * @param  Closure(Tenant): void  $callback
     * @return list<string> chaves dos inquilinos pulados
     */
    public function eachAvailable(Closure $callback): array
    {
        $skipped = [];
        foreach ($this->all() as $tenant) {
            if (! $this->isAvailable($tenant)) {
                Log::warning('[tenants] Inquilino sem banco pronto; pulado.', ['tenant' => $tenant->key]);
                $skipped[] = $tenant->key;

                continue;
            }
            $this->run($tenant, $callback);
        }

        return $skipped;
    }

    /** O banco do inquilino existe e já recebeu as migrations. */
    public function isAvailable(Tenant $tenant): bool
    {
        return $this->run($tenant, function () {
            try {
                return DB::connection()->getSchemaBuilder()->hasTable('migrations');
            } catch (\Throwable) {
                return false;
            }
        });
    }

    public function switchTo(Tenant|string $tenant): void
    {
        $tenant = is_string($tenant) ? $this->findOrFail($tenant) : $tenant;

        if ($this->current !== null && $this->current->key === $tenant->key) {
            return;
        }

        if ($this->current === null && $tenant->isDefault) {
            // Primeira definição e é o padrão: nada a reconfigurar.
            $this->current = $tenant;
            $this->shareLogContext($tenant);

            return;
        }

        $this->captureBaseline();
        $this->current = $tenant;
        $this->applyConfig($tenant);
        $this->refreshServices();
        $this->shareLogContext($tenant);
    }

    /** Nome do banco do inquilino (o que tenants:create-database cria). */
    public function databaseName(Tenant $tenant): string
    {
        $this->captureBaseline();
        if ($tenant->isDefault) {
            return (string) $this->baseline['db_name'];
        }

        $configured = $this->app['config']->get('database.connections.'.$tenant->connectionName().'.database');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return $tenant->database ?? $this->baseline['db_name'].'_'.$tenant->key;
    }

    /** Conexão de banco do inquilino (a padrão da aplicação, para o inquilino padrão). */
    public function connectionName(Tenant $tenant): string
    {
        $this->captureBaseline();

        return $tenant->isDefault ? (string) $this->baseline['db_connection'] : $tenant->connectionName();
    }

    /** Conexão do servidor de banco, para criar o banco de um inquilino. */
    public function baselineConnection(): string
    {
        $this->captureBaseline();

        return (string) $this->baseline['db_connection'];
    }

    /** Raiz das URLs absolutas do inquilino (APP_URL + prefixo). */
    public function rootUrl(?Tenant $tenant = null): string
    {
        // Sem capturar a configuração aqui: isto roda no boot, e a captura tem de esperar a primeira
        // troca real de inquilino (nos testes, o banco padrão só é definido depois do boot).
        $tenant ??= $this->current();
        $appUrl = $this->baseline['app_url'] ?? (string) $this->app['config']->get('app.url');

        return rtrim($appUrl, '/').$tenant->basePath();
    }

    private function captureBaseline(): void
    {
        if ($this->baseline !== null) {
            return;
        }

        $config = $this->app['config'];
        $connection = (string) $config->get('database.default');

        $this->baseline = [
            'db_connection' => $connection,
            'db_name' => (string) $config->get("database.connections.{$connection}.database"),
            'cache_prefix' => (string) $config->get('cache.prefix', ''),
            'session_cookie' => (string) $config->get('session.cookie'),
            'session_path' => (string) $config->get('session.path', '/'),
            'local_root' => $config->get('filesystems.disks.local.root'),
            'public_root' => $config->get('filesystems.disks.public.root'),
            'public_url' => $config->get('filesystems.disks.public.url'),
            'app_key' => (string) $config->get('app.key'),
            'app_url' => (string) $config->get('app.url'),
            'asset_url' => $config->get('app.asset_url'),
        ];
    }

    private function applyConfig(Tenant $tenant): void
    {
        $config = $this->app['config'];
        $b = $this->baseline;

        if ($tenant->isDefault) {
            $config->set([
                'database.default' => $b['db_connection'],
                'cache.prefix' => $b['cache_prefix'],
                'session.cookie' => $b['session_cookie'],
                'session.path' => $b['session_path'],
                'filesystems.disks.local.root' => $b['local_root'],
                'filesystems.disks.public.root' => $b['public_root'],
                'filesystems.disks.public.url' => $b['public_url'],
                'app.key' => $b['app_key'],
                'app.asset_url' => $b['asset_url'],
                'mail' => $this->baseMail,
            ]);

            return;
        }

        $connection = $tenant->connectionName();
        if (! is_array($config->get("database.connections.{$connection}"))) {
            $settings = (array) $config->get("database.connections.{$b['db_connection']}");
            $settings['database'] = $tenant->database ?? $b['db_name'].'_'.$tenant->key;
            $config->set("database.connections.{$connection}", $settings);
        }

        $appUrl = rtrim($b['app_url'], '/');

        $config->set([
            'database.default' => $connection,
            'cache.prefix' => ($b['cache_prefix'] !== '' ? rtrim($b['cache_prefix'], '-_:').'-' : '').$tenant->key.'-',
            'session.cookie' => $b['session_cookie'].'-'.$tenant->key,
            'session.path' => $tenant->basePath(),
            'filesystems.disks.local.root' => storage_path('app/tenants/'.$tenant->key.'/private'),
            'filesystems.disks.public.root' => storage_path('app/public/tenants/'.$tenant->key),
            'filesystems.disks.public.url' => $appUrl.'/storage/tenants/'.$tenant->key,
            'app.key' => $this->derivedKey($b['app_key'], $tenant),
            // Assets do Vite (/build) e do public/ continuam na raiz do domínio.
            'app.asset_url' => $b['asset_url'] ?? $appUrl,
            'mail' => $this->baseMail,
        ]);
    }

    private function derivedKey(string $appKey, Tenant $tenant): string
    {
        $raw = str_starts_with($appKey, 'base64:') ? base64_decode(substr($appKey, 7)) : $appKey;
        $cipher = (string) $this->app['config']->get('app.cipher', 'AES-256-CBC');
        $length = str_contains(strtoupper($cipher), '128') ? 16 : 32;

        return 'base64:'.base64_encode(substr(hash_hmac('sha256', 'tenant:'.$tenant->key, (string) $raw, true), 0, $length));
    }

    private function refreshServices(): void
    {
        $app = $this->app;

        DB::setDefaultConnection((string) $app['config']->get('database.default'));

        // Os brokers de senha guardam a conexão (tokens de convite/redefinição) do inquilino em que nasceram.
        // O RateLimiter fica: os limites nomeados são registrados nele no boot (na requisição real o
        // inquilino é decidido antes do boot, então ele já nasce com o cache do inquilino).
        foreach (['encrypter', 'cache.store', 'session.store', 'auth.password', 'auth.password.broker'] as $abstract) {
            $app->forgetInstance($abstract);
        }

        if ($app->resolved('cache')) {
            $app['cache']->forgetDriver();
            $app->forgetInstance('cache');
        }
        if ($app->resolved('session')) {
            $app->forgetInstance('session');
        }
        if ($app->resolved('filesystem')) {
            $app['filesystem']->forgetDisk(['local', 'public']);
        }
        if ($app->resolved('mail.manager')) {
            $app['mail.manager']->forgetMailers();
        }

        foreach (['cache', 'cache.store', 'session', 'session.store', 'encrypter', 'filesystem', 'mail.manager', 'mailer', 'auth.password'] as $facadeAccessor) {
            Facade::clearResolvedInstance($facadeAccessor);
        }

        if ($app->resolved('url')) {
            URL::forceRootUrl($this->rootUrl());
            // asset() continua na raiz do domínio (/build, /images), também no inquilino com prefixo.
            URL::useAssetOrigin($app['config']->get('app.asset_url'));
        }

        if ($app->isBooted()) {
            try {
                $this->applyMailSettings();
                if ($app->resolved('mail.manager')) {
                    $app['mail.manager']->forgetMailers();
                }
            } catch (\Throwable) {
                // Banco do inquilino ainda não criado/migrado: fica o e-mail do .env.
            }
        }
    }

    /**
     * Remetente do inquilino corrente. Na Talents, só o SMTP do painel, como sempre. No inquilino, depois do SMTP
     * gravado no banco dele: nome do remetente da marca (Configuração → Marca) > nome do SMTP do painel > nome da
     * marca; e o e-mail de resposta da marca, quando preenchido.
     */
    public function applyMailSettings(): void
    {
        $config = $this->app['config'];
        $baseName = $config->get('mail.from.name');

        MailSetting::applyToRuntimeConfig();

        if ($this->current()->isDefault) {
            return;
        }

        $identity = TenantBrand::mailIdentity();
        if ($identity['from_name'] !== null) {
            $config->set('mail.from.name', $identity['from_name']);
        } elseif ($config->get('mail.from.name') === $baseName) {
            $config->set('mail.from.name', TenantBrand::name());
        }

        if ($identity['reply_to'] !== null) {
            $config->set('mail.reply_to', ['address' => $identity['reply_to'], 'name' => $config->get('mail.from.name')]);
        }
    }

    private function shareLogContext(Tenant $tenant): void
    {
        if ($this->app->resolved('log')) {
            Log::shareContext(['tenant' => $tenant->key]);
        }
    }

    private function mountUnderBasePath(Request $request, Tenant $tenant): void
    {
        $server = $request->server->all();
        $basePath = $tenant->basePath();

        $uri = (string) ($server['REQUEST_URI'] ?? $request->getRequestUri());
        $pathOnly = explode('?', $uri, 2)[0];
        if (strcasecmp(rtrim($pathOnly, '/'), $basePath) === 0 && ! str_ends_with($pathOnly, '/')) {
            // "/passeg" → "/passeg/": o Symfony só reconhece o base path com a barra.
            $server['REQUEST_URI'] = $basePath.'/'.substr($uri, strlen($pathOnly));
        } elseif (strncasecmp($pathOnly, $basePath.'/', strlen($basePath) + 1) === 0 && ! str_starts_with($pathOnly, $basePath.'/')) {
            $server['REQUEST_URI'] = $basePath.substr($uri, strlen($basePath));
        }

        $server['SCRIPT_FILENAME'] = public_path('index.php');
        $server['SCRIPT_NAME'] = $basePath.'/index.php';
        $server['PHP_SELF'] = $basePath.'/index.php';

        $request->initialize(
            $request->query->all(),
            $request->request->all(),
            $request->attributes->all(),
            $request->cookies->all(),
            $request->files->all(),
            $server,
            $request->getContent(),
        );
    }
}
