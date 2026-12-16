<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Survey;
use App\Models\TenantCrossAction;
use App\Models\User;
use App\Support\Nr1Shell\Nr1Shell;
use App\Support\Nr1Shell\Nr1ShellContext;
use App\Tenancy\Concerns\BelongsToTenant;
use Closure;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Reflector;
use Inertia\Response as InertiaResponse;
use ReflectionProperty;

/**
 * «Atuar como o inquilino do registro» (PRD 2.7): a equipe interna da Talents tem autonomia total sobre os clientes da
 * PASSEG. Quando a requisição da Talents abre ou age sobre um registro da PASSEG (a empresa e tudo o que é dela), os
 * DADOS rodam no contexto da PASSEG — filtro de `tenant_key`, chave de criptografia, disco, cache, catálogos, SMTP e
 * fila, exatamente como no /passeg — e a MOLDURA continua da Talents: login, sessão, cookie, permissões (do usuário da
 * Talents), marca, menu, notificações, links e redirecionamentos ({@see TenantManager::runData()}).
 *
 * Ponto único da troca: {@see Middleware\ActAsRecordTenant} decide o inquilino e resolve os parâmetros da rota nele;
 * {@see RecordTenantControllerDispatcher} executa a ação do controller (e monta a resposta) nele. Mão única: só o
 * inquilino leitor de {@see CrossTenantReader::READS} (a Talents) e só a equipe interna dele; a PASSEG não alcança a
 * Talents por nenhuma rota.
 */
final class RecordTenantContext
{
    /** Atributo da requisição com a chave do inquilino dos dados (ex.: «passeg»). */
    public const ATTRIBUTE = 'tenancy.record_tenant';

    /** Empresa em foco no painel NR-1 (mesma chave de {@see Nr1ShellContext}). */
    private const NR1_SESSION_COMPANY = 'nr1_shell.company_id';

    /** Inquilino dos dados da empresa em foco, gravado só quando esta sessão abriu o painel com os dados dele. */
    private const NR1_SESSION_TENANT = 'nr1_shell.record_tenant';

    /** Campo do formulário «Nova empresa» que cadastra a empresa direto num inquilino lido. */
    public const CREATE_FIELD = 'cadastro_inquilino';

    public function __construct(
        private readonly TenantManager $tenants,
        private readonly CrossTenantReader $reader,
    ) {}

    /**
     * Inquilino lido dono do registro da requisição, ou null (registro do próprio inquilino, rota sem registro de
     * cliente, usuário fora da equipe interna do inquilino leitor).
     */
    public function resolve(Request $request): ?string
    {
        $route = $request->route();
        if (! $route instanceof Route || ! $this->reader->allowedFor($request->user())) {
            return null;
        }
        $sources = $this->reader->sources();

        // 1) Parâmetros com modelo de inquilino na assinatura (implícitos): o primeiro que é de um inquilino lido.
        foreach ($route->signatureParameters(['subClass' => UrlRoutable::class]) as $parameter) {
            $class = Reflector::getParameterClassName($parameter);
            $value = $route->parameter($parameter->getName());
            if ($class === null || $value === null || $value instanceof Model || ! in_array(BelongsToTenant::class, class_uses_recursive($class), true)) {
                continue;
            }
            $model = new $class;
            $key = $this->ownerOf($model, $route->bindingFieldFor($parameter->getName()) ?? $model->getRouteKeyName(), $value, $sources);
            if ($key !== null) {
                return $key;
            }
        }

        // 2) Ids de empresa sem modelo na assinatura (endereços antigos das fichas de cliente da PASSEG).
        foreach (['empresa', 'foreignCompany'] as $name) {
            $value = $route->parameter($name);
            if (is_numeric($value) && ($key = $this->ownerOf(new Company, 'id', $value, $sources)) !== null) {
                return $key;
            }
        }

        $name = (string) $route->getName();

        // 3) Painel NR-1: empresa ou campanha pedida na URL; sem elas, a empresa em foco na sessão.
        if ($this->isNr1Panel($name)) {
            if ($request->query('empresa') !== null) {
                return $this->ownerOf(new Company, 'id', $request->query('empresa'), $sources);
            }
            if ($request->query('campanha') !== null) {
                return $this->ownerOf(new Survey, 'id', $request->query('campanha'), $sources);
            }
            // Empresa em foco: só vale se esta sessão abriu o painel com os dados daquele inquilino ({@see rememberNr1()}).
            $session = $request->hasSession() ? $request->session() : null;
            $focused = $session?->get(self::NR1_SESSION_COMPANY);
            $tenant = $session?->get(self::NR1_SESSION_TENANT);
            if ($focused === null || ! in_array($tenant, $sources, true)) {
                return null;
            }

            return $this->ownerOf(new Company, 'id', $focused, $sources) === $tenant ? $tenant : null;
        }

        // 4) «Nova empresa» cadastrada direto como cliente de um inquilino lido.
        if ($name === 'admin.companies.store' && in_array($request->input(self::CREATE_FIELD), $sources, true)) {
            return (string) $request->input(self::CREATE_FIELD);
        }

        return null;
    }

    /** Painel NR-1: lembra (ou esquece) que a empresa em foco desta sessão é de um inquilino lido. */
    public function rememberNr1(Request $request, ?string $key): void
    {
        if (! $request->hasSession() || ! $this->isNr1Panel((string) $request->route()?->getName())) {
            return;
        }
        $key === null
            ? $request->session()->forget(self::NR1_SESSION_TENANT)
            : $request->session()->put(self::NR1_SESSION_TENANT, $key);
    }

    /**
     * O usuário da Talents continua sendo quem autoriza: o vínculo ativo (papel, Owner) e a matriz de permissões ficam
     * carregados nele antes da troca, para que as checagens dentro da ação leiam a Talents e não a PASSEG.
     */
    public function pinUser(?User $user): void
    {
        $workspace = $user?->activeWorkspace();
        if ($workspace !== null && $workspace->isTalents()) {
            $workspace->loadMissing('adminPermissions');
        }
    }

    /** Resolve os parâmetros da rota (implícitos e explícitos) no inquilino dos dados. */
    public function bindRoute(Router $router, Route $route, string $key): void
    {
        $this->tenants->runData($key, function () use ($router, $route) {
            $router->substituteBindings($route);
            $router->substituteImplicitBindings($route);
        });
    }

    /**
     * Executa a ação do controller no inquilino dos dados e monta a resposta lá (props da página, inclusive as
     * adiadas); a página inteira (primeira visita, sem X-Inertia) é desenhada na moldura, com a marca da Talents.
     */
    public function act(Request $request, string $key, Closure $action): mixed
    {
        $fullPage = null;
        $authorship = app(TenantAuthorship::class);
        $response = $this->tenants->runData($key, function () use ($request, $action, $authorship, &$fullPage) {
            // Autoria: o que a ação gravar com o id do usuário da Talents fica com a «Equipe Talents» da PASSEG.
            $authorship->actingAs($request->user());
            try {
                $result = $action();
            } finally {
                $authorship->actingAs(null);
            }
            if ($result instanceof InertiaResponse && ! $request->header('X-Inertia')) {
                $fullPage = $result;
                $request->headers->set('X-Inertia', 'true');
                try {
                    return $result->toResponse($request)->getData(true);
                } finally {
                    $request->headers->remove('X-Inertia');
                }
            }

            $response = Router::toResponse($request, $result);
            $this->audit($request, $response->getStatusCode());

            return $response;
        });

        if ($fullPage === null) {
            return $response;
        }

        $rootView = (new ReflectionProperty($fullPage, 'rootView'))->getValue($fullPage);
        $viewData = (array) (new ReflectionProperty($fullPage, 'viewData'))->getValue($fullPage);

        return response()->view($rootView, $viewData + ['page' => $response]);
    }

    /** Ação de escrita sobre dados de outro inquilino: quem (usuário da Talents), o quê e quando, no inquilino dos dados. */
    private function audit(Request $request, int $status): void
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $actor = $request->user();
        TenantCrossAction::query()->create([
            'actor_tenant_key' => $this->tenants->frame()->key,
            'actor_user_id' => $actor?->getKey(),
            'actor_name' => $actor?->name,
            'actor_email' => $actor?->email,
            'method' => $request->method(),
            'route_name' => $request->route()?->getName(),
            'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 500),
            'status' => $status,
        ]);
    }

    /** Selo da moldura: os dados em uso são de outro inquilino (chave e nome), ou null. */
    public function badge(Request $request): ?array
    {
        $key = $request->attributes->get(self::ATTRIBUTE);

        return is_string($key) ? ['key' => $key, 'label' => $this->reader->label($key)] : null;
    }

    private function isNr1Panel(string $routeName): bool
    {
        if ($routeName === 'nr1.preview') {
            return true;
        }

        return str_starts_with($routeName, 'nr1.')
            && array_key_exists(substr($routeName, 4), Nr1Shell::SECTIONS)
            && $routeName !== 'nr1.minha-jornada';
    }

    /**
     * Inquilino lido dono do registro ($field = $value), ou null. Consulta sem o filtro só por chave e restrita aos
     * inquilinos de {@see CrossTenantReader::READS}. Só registro de CLIENTE troca o contexto: a empresa, o que é dela
     * (`company_id` preenchido) e os usuários da empresa cliente. O que é interno do outro inquilino (equipe dele,
     * financeiro, comercial, reuniões, quadros, catálogos) continua fora de alcance (404), gerido só no /passeg.
     *
     * @param  list<string>  $sources
     */
    private function ownerOf(Model $model, string $field, mixed $value, array $sources): ?string
    {
        if ($sources === [] || ! is_scalar($value) || (string) $value === '') {
            return null;
        }

        $row = $model->newQueryWithoutScopes()
            ->where($model->qualifyColumn($field), $value)
            ->whereIn($model->qualifyColumn('tenant_key'), $sources)
            ->first();
        if ($row === null || ! $this->isClientRecord($row)) {
            return null;
        }
        $key = $row->getAttribute('tenant_key');

        return is_string($key) ? $key : null;
    }

    private function isClientRecord(Model $row): bool
    {
        if ($row instanceof Company) {
            return true;
        }
        if ($row instanceof User) {
            return in_array($row->getRawOriginal('role'), [UserRole::CompanyAdmin->value, UserRole::CompanyUser->value], true);
        }

        return $row->getAttribute('company_id') !== null;
    }
}
