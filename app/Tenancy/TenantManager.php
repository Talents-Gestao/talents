<?php

namespace App\Tenancy;

use App\Models\MailSetting;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/**
 * Contexto do inquilino corrente. Banco único (PRD 2.7): os dados dos inquilinos ficam no mesmo banco, separados
 * por `tenant_key` (filtro em {@see Concerns\BelongsToTenant}, {@see TenantDb} e {@see TenantPresenceVerifier}, que
 * leem {@see currentKey()}). Trocar o inquilino reconfigura, no processo atual, o resto do que separa um lado do
 * outro: prefixo de cache (e da sessão no Redis), cookie de sessão (nome e path), raiz dos discos local e público,
 * chave de criptografia (derivada da APP_KEY, para que um cookie ou valor cifrado de um lado não decifre no
 * outro), raiz das URLs geradas e SMTP. A conexão de banco é sempre a mesma.
 *
 * Na requisição HTTP o inquilino é decidido pelo primeiro segmento do caminho (/passeg/...) antes
 * de qualquer serviço ser usado; na fila, pelo campo "tenant" do payload do job; nos comandos, por
 * {@see run()} (tenants:run, tenants:create-owner, tenants:copy-catalogs).
 */
class TenantManager
{
    public const REQUEST_ATTRIBUTE = 'tenant';

    private ?Tenant $current = null;

    /** Inquilino da requisição (moldura) durante {@see runData()}; null fora dele. */
    private ?Tenant $frame = null;

    /** Raiz das URLs da requisição (moldura) durante {@see runData()}. */
    private ?string $frameRoot = null;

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

    /** Migrations em execução: o filtro só vale nas tabelas que já têm a coluna (ver {@see appliesTo()}). */
    private static bool $migrating = false;

    /** @var array<string, bool> tabela → tem `tenant_key`, só durante as migrations */
    private static array $columnCache = [];

    public static function migrating(bool $migrating): void
    {
        self::$migrating = $migrating;
        self::$columnCache = [];
    }

    /** Depois de cada migration: a seguinte pode ter criado a coluna. */
    public static function forgetColumnCache(): void
    {
        self::$columnCache = [];
    }

    /**
     * O filtro e o preenchimento de `tenant_key` valem para a tabela. Sempre, fora das migrations; durante elas, só
     * se a tabela já tem a coluna: migrations antigas (backfills com modelos) rodam numa instalação nova antes da
     * migration que criou o `tenant_key`.
     */
    public static function appliesTo(string $table): bool
    {
        if (! self::$migrating) {
            return true;
        }

        return self::$columnCache[$table] ??= Schema::hasColumn($table, 'tenant_key');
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
        // A sessão já aberta da requisição continua a mesma depois de uma passagem temporária por outro inquilino:
        // a troca renova o session.store, e sem isto o que se grava depois (mensagens, erros) iria para um store novo.
        $session = $this->app->resolved('session.store') ? $this->app['session.store'] : null;
        $sessionManager = $this->app->resolved('session') ? $this->app['session'] : null;
        $this->switchTo($tenant);

        try {
            $result = $callback($tenant);
            if ($result instanceof PendingDispatch) {
                // Job::dispatch() só enfileira quando o PendingDispatch é destruído: destruído aqui, ainda no
                // contexto do inquilino, para que o payload leve este inquilino e não o anterior.
                unset($result);

                return null;
            }

            return $result;
        } finally {
            $this->switchTo($previous);

            if ($session !== null && $session->isStarted() && $previous->key !== $tenant->key) {
                if ($sessionManager !== null) {
                    $this->app->instance('session', $sessionManager);
                }
                $this->app->instance('session.store', $session);
                Facade::clearResolvedInstance('session');
                Facade::clearResolvedInstance('session.store');
            }
        }
    }

    /**
     * Dados de outro inquilino dentro da requisição do inquilino corrente (a Talents agindo sobre um cliente da PASSEG,
     * {@see RecordTenantContext}). Troca o que separa os DADOS — filtro de `tenant_key`, chave de criptografia, discos,
     * cache, catálogos, SMTP, o inquilino dos jobs e a raiz das URLs públicas (links de e-mail, convites, boas-vindas) —
     * e mantém a MOLDURA da requisição: a mesma sessão (os mesmos objetos e o mesmo cookie), as URLs das telas internas
     * (links e redirecionamentos do admin e do NR-1 continuam na raiz do inquilino da requisição, {@see frameRoot()} e
     * {@see TenantAwareUrlGenerator}) e {@see frame()} para o que a moldura monta (marca, menu, permissões,
     * notificações; {@see inFrame()}). Volta ao fim.
     *
     * @template T
     *
     * @param  Closure(Tenant): T  $callback
     * @return T
     */
    public function runData(Tenant|string $tenant, Closure $callback): mixed
    {
        $tenant = is_string($tenant) ? $this->findOrFail($tenant) : $tenant;
        $previous = $this->current();
        if ($previous->key === $tenant->key) {
            return $callback($tenant);
        }

        $keep = [];
        foreach (['session', 'session.store'] as $abstract) {
            if ($this->app->resolved($abstract)) {
                $keep[$abstract] = $this->app[$abstract];
            }
        }
        $config = $this->app['config'];
        $sessionConfig = ['session.cookie' => $config->get('session.cookie'), 'session.path' => $config->get('session.path')];
        $root = $this->app->resolved('url') ? $this->app['url']->to('/') : null;
        $frame = $this->frame;
        $frameRoot = $this->frameRoot;
        $this->frame ??= $previous;
        $this->frameRoot ??= $root;

        $this->switchTo($tenant);
        $this->keepFrame($keep, $sessionConfig, null);

        try {
            $result = $callback($tenant);
            if ($result instanceof PendingDispatch) {
                // Como em run(): o job é enfileirado ainda no contexto do inquilino dos dados.
                unset($result);

                return null;
            }

            return $result;
        } finally {
            $this->switchTo($previous);
            $this->frame = $frame;
            $this->frameRoot = $frameRoot;
            $this->keepFrame($keep, $sessionConfig, $frame === null ? $root : null);
        }
    }

    /** Inquilino da moldura (o da requisição) enquanto os dados são de outro; fora disso, o corrente. */
    public function frame(): Tenant
    {
        return $this->frame ?? $this->current();
    }

    /** Raiz das URLs da moldura (a da requisição) durante {@see runData()}; null fora dele. */
    public function frameRoot(): ?string
    {
        return $this->frameRoot === null ? null : rtrim($this->frameRoot, '/');
    }

    /** Há dados de outro inquilino em uso nesta requisição ({@see runData()}). */
    public function inDataContext(): bool
    {
        return $this->frame !== null && $this->frame->key !== $this->current()->key;
    }

    /**
     * Executa $callback no inquilino da moldura (ex.: props compartilhadas do layout montadas durante uma ação sobre
     * dados de outro inquilino). Fora de {@see runData()}, só executa.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function inFrame(Closure $callback): mixed
    {
        return $this->inDataContext() ? $this->runData($this->frame, fn () => $callback()) : $callback();
    }

    /**
     * Sessão e cookie da moldura de volta depois de uma troca (a troca renova o session.store) e, ao sair do último
     * nível, a raiz de URL da requisição.
     *
     * @param  array<string, object>  $keep
     * @param  array<string, mixed>  $sessionConfig
     */
    private function keepFrame(array $keep, array $sessionConfig, ?string $root): void
    {
        $this->app['config']->set($sessionConfig);
        foreach ($keep as $abstract => $instance) {
            $this->app->instance($abstract, $instance);
            Facade::clearResolvedInstance($abstract);
        }
        if ($root !== null && $this->app->resolved('url')) {
            URL::forceRootUrl(rtrim($root, '/'));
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

        $this->baseline = [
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

        $appUrl = rtrim($b['app_url'], '/');

        $config->set([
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
                // Banco indisponível ou migrations pendentes: fica o e-mail do .env.
            }
        }
    }

    /**
     * Remetente do inquilino corrente. Na Talents, só o SMTP do painel, como sempre. No inquilino, depois do SMTP
     * gravado para ele: nome do remetente da marca (Configuração → Marca) > `tenants.{chave}.mail.from_name` > nome do
     * SMTP do painel > nome da marca; e o e-mail de resposta da marca, quando preenchido. Só o nome muda: o endereço
     * segue o do SMTP. Sem SMTP próprio, ver {@see useEnvSmtpForTenant()}.
     */
    public function applyMailSettings(): void
    {
        $config = $this->app['config'];
        $baseName = $config->get('mail.from.name');

        MailSetting::applyToRuntimeConfig();

        if ($this->current()->isDefault) {
            return;
        }

        if (! MailSetting::smtpConfigured()) {
            $this->useEnvSmtpForTenant();
        }

        $identity = TenantBrand::mailIdentity();
        $configuredName = $config->get('tenants.tenants.'.$this->current()->key.'.mail.from_name');
        if ($identity['from_name'] !== null) {
            $config->set('mail.from.name', $identity['from_name']);
        } elseif (is_string($configuredName) && trim($configuredName) !== '') {
            $config->set('mail.from.name', trim($configuredName));
        } elseif ($config->get('mail.from.name') === $baseName) {
            $config->set('mail.from.name', TenantBrand::name());
        }

        if ($identity['reply_to'] !== null) {
            $config->set('mail.reply_to', ['address' => $identity['reply_to'], 'name' => $config->get('mail.from.name')]);
        }
    }

    /**
     * Inquilino sem SMTP próprio envia pelo SMTP salvo no painel do inquilino principal (Talents), com o nome da marca
     * dele como remetente (aplicado logo depois, em applyMailSettings). Sem SMTP no principal também, fica o MAIL_*
     * do .env. Endereço do remetente: o de `tenants.{chave}.mail.from_address`, se configurado; senão o do principal.
     * Único ponto desse comportamento; a leitura entre inquilinos fica em {@see TenantMailFallback}.
     */
    private function useEnvSmtpForTenant(): void
    {
        if (! TenantMailFallback::apply($this->default(), $this->baselineEncrypter())) {
            return;
        }

        $config = $this->app['config'];
        $own = $config->get('tenants.tenants.'.$this->current()->key.'.mail', []);
        if (is_array($own) && filled($own['from_address'] ?? null)) {
            $config->set('mail.from.address', (string) $own['from_address']);
        }
    }

    /** Encrypter com a chave do inquilino principal (a APP_KEY original), para ler o SMTP dele. */
    private function baselineEncrypter(): Encrypter
    {
        $key = (string) ($this->baseline['app_key'] ?? $this->app['config']->get('app.key'));
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7)) : $key;

        return new Encrypter((string) $raw, (string) $this->app['config']->get('app.cipher', 'AES-256-CBC'));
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
