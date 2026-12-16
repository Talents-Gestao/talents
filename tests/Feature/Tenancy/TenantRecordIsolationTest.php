<?php

namespace Tests\Feature\Tenancy;

use App\Enums\CommercialProductPricingType;
use App\Enums\FinanceBankAccountType;
use App\Enums\FinancePayableStatus;
use App\Enums\FinanceReceivableStatus;
use App\Enums\MeetingStatus;
use App\Enums\StrategicCalendarItemKind;
use App\Models\CommercialProduct;
use App\Models\CommercialProposal;
use App\Models\Company;
use App\Models\CompanyEmployee;
use App\Models\CompanyNotice;
use App\Models\Complaint;
use App\Models\Department;
use App\Models\FeedbackTemplate;
use App\Models\FinanceBankAccount;
use App\Models\FinancePayable;
use App\Models\FinanceReceivable;
use App\Models\Meeting;
use App\Models\Position;
use App\Models\StrategicCalendarItem;
use App\Models\Survey;
use App\Models\SurveyTemplate;
use App\Models\TaskBoard;
use App\Models\TeamSuggestion;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Reflector;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Concerns\UsesPassegTenant;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * Isolamento por registro no banco único (PRD 2.7), no padrão dos testes de IDOR: com os dois inquilinos cheios de
 * dados de todos os módulos, a PASSEG não lista, não abre, não edita, não exclui e não exporta nada da Talents, por
 * nenhuma rota do admin, do portal ou do NR-1, e os tokens públicos só abrem no próprio prefixo. Na outra mão, a
 * única exceção (RecordTenantContext): a equipe interna da Talents opera os registros de CLIENTE da PASSEG, sem erro
 * dos dois lados; usuário de empresa cliente da Talents e o que é interno da PASSEG continuam fora de alcance.
 * Obrigatório antes de liberar /passeg.
 */
class TenantRecordIsolationTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;
    use UsesPassegTenant;

    private const MARKER = ['talents' => 'Iso-Talents-7Q2', 'passeg' => 'Iso-Passeg-4K9'];

    /** Telas da Talents que listam os clientes da PASSEG misturados aos próprios (nome da empresa). */
    private const TALENTS_READS_PASSEG_CLIENTS = ['admin.companies.index', 'nr1.empresas', 'nr1.campaign-companies'];

    /** Registros internos da PASSEG (sem empresa cliente): a equipe da Talents não os alcança (só no /passeg). */
    private const PASSEG_INTERNAL = [
        SurveyTemplate::class, TaskBoard::class, CommercialProposal::class, CommercialProduct::class,
        FinanceBankAccount::class, FinanceReceivable::class, FinancePayable::class, Meeting::class,
    ];

    public function test_passeg_cannot_reach_any_talents_record_by_any_route(): void
    {
        Queue::fake();
        $talents = $this->seedWorld('talents');
        $passeg = $this->inPasseg(fn () => $this->seedWorld('passeg'));

        $this->assertCrossSweepRefused($passeg['actors'], $talents, '/passeg', self::MARKER['talents']);
    }

    public function test_talents_company_users_and_passeg_internal_records_stay_out_of_reach(): void
    {
        Queue::fake();
        $talents = $this->seedWorld('talents');
        $passeg = $this->inPasseg(fn () => $this->seedWorld('passeg'));

        // Usuário de empresa cliente da Talents: nada da PASSEG, por nenhuma rota do portal.
        $this->assertCrossSweepRefused($talents['actors'], $passeg, '', self::MARKER['passeg'],
            fn (string $name) => str_starts_with($name, 'client.'), 20);

        // Equipe da Talents: o que é interno da PASSEG (equipe, financeiro, comercial, reuniões, quadros, catálogo).
        $internal = ['actors' => $passeg['actors'], 'records' => array_intersect_key($passeg['records'], array_flip(self::PASSEG_INTERNAL))];
        $this->assertCrossSweepRefused($talents['actors'], $internal, '', self::MARKER['passeg'],
            fn (string $name) => ! str_starts_with($name, 'client.'), 30);
    }

    public function test_talents_team_operates_passeg_client_records_and_passeg_screens_keep_working(): void
    {
        Queue::fake();
        $talents = $this->seedWorld('talents');
        $passeg = $this->inPasseg(fn () => $this->seedWorld('passeg'));
        $clientRecords = array_diff_key($passeg['records'], array_flip(self::PASSEG_INTERNAL));
        $talentsBefore = $this->snapshot($talents['records']);

        // Toda rota do admin e do NR-1 com registro de cliente da PASSEG, pela equipe da Talents: nenhum erro (as
        // leituras primeiro; exclusões por último) e nada da Talents alterado.
        $errors = [];
        $covered = 0;
        foreach ($this->routesWith($clientRecords, fn (string $name) => ! str_starts_with($name, 'client.')) as [$method, $uri, $name]) {
            $response = $this->actingAsMfa($talents['actors']['owner'])->call($method, $uri);
            $covered++;
            if ($response->getStatusCode() >= 500) {
                $errors[] = "{$method} {$uri} ({$name}): ".$response->getStatusCode().' '.(string) $response->exception?->getMessage();
            }
        }
        $this->assertGreaterThan(100, $covered, 'Varredura cobriu poucas rotas.');
        $this->assertSame([], $errors);
        $this->assertSame($talentsBefore, $this->snapshot($talents['records']), 'Registro da Talents foi alterado.');

        // Depois disso, as telas do /passeg (leitura) seguem abrindo, sem FK de usuário quebrada.
        $errors = [];
        foreach ($this->routesWith($this->inPasseg(fn () => array_filter(array_map(fn (Model $m) => $m->fresh(), $passeg['records']))), fn (string $name) => true) as [$method, $uri, $name]) {
            if ($method !== 'GET') {
                continue;
            }
            $actor = str_starts_with($name, 'client.') ? $passeg['actors']['company'] : $passeg['actors']['owner'];
            $response = $this->actingAsMfa($actor)->get('/passeg'.$uri);
            if ($response->getStatusCode() >= 500) {
                $errors[] = "GET /passeg{$uri} ({$name}): ".$response->getStatusCode().' '.(string) $response->exception?->getMessage();
            }
        }
        $this->assertSame([], $errors);
    }

    /**
     * Rotas do admin, do portal e do NR-1 com os ids dos registros dados, leituras primeiro e exclusões por último.
     *
     * @param  array<class-string<Model>, Model>  $records
     * @param  Closure(string): bool  $filter
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function routesWith(array $records, Closure $filter): array
    {
        $order = ['GET' => 0, 'POST' => 1, 'PUT' => 2, 'PATCH' => 3, 'DELETE' => 4];
        $calls = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();
            if (preg_match('/^(admin|client|nr1)\./', $name) !== 1 || ! $filter($name)) {
                continue;
            }
            $uri = $this->uriWithForeignIds($route, $records);
            if ($uri !== null) {
                $method = (string) collect($route->methods())->reject(fn (string $m) => $m === 'HEAD')->first();
                $calls[] = [$method, $uri, $name];
            }
        }
        usort($calls, fn (array $a, array $b) => ($order[$a[0]] ?? 5) <=> ($order[$b[0]] ?? 5));

        return $calls;
    }

    public function test_lists_and_exports_show_only_own_tenant_data(): void
    {
        Queue::fake();
        $talents = $this->seedWorld('talents');
        $passeg = $this->inPasseg(fn () => $this->seedWorld('passeg'));

        $uris = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => in_array('GET', $route->methods(), true)
                && preg_match('/^(admin|client|nr1)\./', (string) $route->getName()) === 1
                && ! str_contains($route->uri(), '{'))
            ->mapWithKeys(fn (RoutingRoute $route) => ['/'.ltrim($route->uri(), '/') => (string) $route->getName()]);

        $this->assertGreaterThan(80, $uris->count());

        $leaks = [];
        foreach ($uris as $uri => $name) {
            $actorKey = str_starts_with($name, 'client.') ? 'company' : 'owner';
            foreach ([['', $talents, self::MARKER['passeg']], ['/passeg', $passeg, self::MARKER['talents']]] as [$prefix, $world, $foreignMarker]) {
                $response = $this->actingAsMfa($world['actors'][$actorKey])->get($prefix.$uri);
                $body = $this->body($response);
                // Mão única e intencional (CrossTenantReader): na Talents, a lista de Clientes e os seletores do NR-1
                // mostram a identificação dos clientes da PASSEG. Só o nome da empresa sai; qualquer outro dado da
                // PASSEG continua sendo vazamento. No /passeg nada da Talents aparece, sem exceção.
                if ($prefix === '' && in_array($name, self::TALENTS_READS_PASSEG_CLIENTS, true)) {
                    $body = str_replace("Empresa {$foreignMarker}", '', $body);
                }
                if ($response->getStatusCode() < 500 && str_contains($body, $foreignMarker)) {
                    $leaks[] = "{$prefix}{$uri}: dado do outro inquilino";
                }
            }
        }

        $this->assertSame([], $leaks);
    }

    public function test_public_token_pages_open_only_under_their_own_prefix(): void
    {
        $talents = $this->seedWorld('talents');
        $passeg = $this->inPasseg(fn () => $this->seedWorld('passeg'));

        foreach (['' => [$talents, $passeg], '/passeg' => [$passeg, $talents]] as $prefix => [$own, $foreign]) {
            $ownCompany = $own['records'][Company::class];
            $foreignCompany = $foreign['records'][Company::class];

            $this->get("{$prefix}/pesquisa/{$own['records'][Survey::class]->public_token}")->assertOk();
            $this->get("{$prefix}/pesquisa/{$foreign['records'][Survey::class]->public_token}")->assertNotFound();

            $this->get("{$prefix}/denuncia/{$ownCompany->complaints_public_token}")->assertOk();
            $this->get("{$prefix}/denuncia/{$foreignCompany->complaints_public_token}")->assertNotFound();
            $this->get("{$prefix}/sugestoes/{$foreignCompany->complaints_public_token}")->assertNotFound();
        }
    }

    /**
     * Dados de todos os módulos com o marcador do inquilino no nome: empresa (com NR-1), campanha, cadastro, feedback,
     * tarefas, comercial, financeiro, denúncia, sugestão, aviso, calendário e reunião.
     *
     * @return array{actors: array{owner: User, company: User}, records: array<class-string<Model>, Model>}
     */
    private function seedWorld(string $tenant): array
    {
        $marker = self::MARKER[$tenant];
        $fixture = $this->createSurveyFixture(['title' => "Campanha {$marker}"]);
        $company = $fixture->company;
        $company->update(['name' => "Empresa {$marker}", 'portal_slug' => 'portal-'.$tenant, 'portal_enabled' => true]);

        $owner = User::factory()->talentsOwner()->mfaVerified()->create(['name' => "Owner {$marker}"]);
        $companyAdmin = User::factory()->companyAdmin($company->id)->mfaVerified()->create(['company_id' => $company->id, 'name' => "Admin {$marker}"]);

        $account = FinanceBankAccount::query()->create([
            'name' => "Conta {$marker}", 'type' => FinanceBankAccountType::Checking, 'initial_balance_cents' => 0, 'is_active' => true,
        ]);

        $records = [
            Company::class => $company,
            Survey::class => $fixture->survey,
            SurveyTemplate::class => $fixture->template,
            User::class => $companyAdmin,
            Department::class => Department::query()->create(['company_id' => $company->id, 'name' => "Setor {$marker}"]),
            Position::class => Position::query()->create(['company_id' => $company->id, 'name' => "Cargo {$marker}"]),
            CompanyEmployee::class => CompanyEmployee::query()->create([
                'company_id' => $company->id, 'name' => "Colaborador {$marker}", 'email' => 'colaborador@iso.test', 'is_active' => true,
            ]),
            FeedbackTemplate::class => FeedbackTemplate::query()->create(['company_id' => $company->id, 'title' => "Modelo {$marker}", 'is_active' => true]),
            TaskBoard::class => TaskBoard::query()->create(['name' => "Quadro {$marker}", 'company_id' => null, 'is_archived' => false]),
            CommercialProposal::class => CommercialProposal::query()->create([
                'code' => 'PROP-2026-0001', 'client_name' => "Prospect {$marker}", 'is_closed' => false, 'total_final_cents' => 1000,
            ]),
            // Mesmo slug nos dois inquilinos: unicidade por inquilino.
            CommercialProduct::class => CommercialProduct::query()->create([
                'name' => "Produto {$marker}", 'slug' => 'produto-isolamento', 'pricing_type' => CommercialProductPricingType::PerEmployee,
                'pricing_config' => ['cents_per_employee' => 100], 'is_active' => true, 'sort_order' => 1,
            ]),
            FinanceBankAccount::class => $account,
            FinanceReceivable::class => FinanceReceivable::query()->create([
                'title' => "Receita {$marker}", 'amount_cents' => 5000, 'due_date' => now()->addDays(5)->toDateString(),
                'status' => FinanceReceivableStatus::Pending, 'bank_account_id' => $account->id, 'created_by' => $owner->id,
            ]),
            FinancePayable::class => FinancePayable::query()->create([
                'title' => "Despesa {$marker}", 'amount_cents' => 3000, 'due_date' => now()->addDays(5)->toDateString(),
                'status' => FinancePayableStatus::Pending, 'created_by' => $owner->id,
            ]),
            Complaint::class => Complaint::query()->create([
                'company_id' => $company->id, 'protocol' => 'DEN-2026-00001', 'category' => 'outros',
                'description' => "Relato {$marker} com detalhes suficientes", 'status' => 'new', 'is_anonymous' => true,
            ]),
            TeamSuggestion::class => TeamSuggestion::query()->create([
                'company_id' => $company->id, 'topic' => 'feedback', 'area' => 'atendimento',
                'message' => "Sugestão {$marker} para o atendimento", 'response_preference' => 'apenas_sugestao', 'status' => 'new',
            ]),
            CompanyNotice::class => CompanyNotice::query()->create([
                'company_id' => $company->id, 'title' => "Aviso {$marker}", 'body' => 'Corpo do aviso.', 'published_at' => now(),
            ]),
            StrategicCalendarItem::class => StrategicCalendarItem::query()->create([
                'title' => "Evento {$marker}", 'kind' => StrategicCalendarItemKind::Event, 'occurs_on' => now()->addDays(3)->toDateString(),
                'company_id' => $company->id, 'source' => 'talents', 'is_published' => true,
            ]),
            Meeting::class => Meeting::query()->create(['title' => "Reunião {$marker}", 'status' => MeetingStatus::Draft, 'created_by' => $owner->id]),
        ];

        foreach ($records as $model) {
            $this->assertSame($tenant, $model->fresh()?->getAttribute('tenant_key'));
        }

        return ['actors' => ['owner' => $owner, 'company' => $companyAdmin], 'records' => $records];
    }

    /**
     * Toda rota do admin, do portal e do NR-1 cujos parâmetros são registros semeados é chamada (com o próprio
     * método) pelo ator do outro inquilino com os ids do mundo alheio: só vale 403 ou 404, nada do outro lado na
     * resposta e nenhum registro alterado.
     *
     * @param  array{owner: User, company: User}  $actors
     * @param  array{actors: array<string, User>, records: array<class-string<Model>, Model>}  $foreign
     */
    private function assertCrossSweepRefused(array $actors, array $foreign, string $prefix, string $foreignMarker, ?Closure $filter = null, int $minimum = 150): void
    {
        $before = $this->snapshot($foreign['records']);
        $failures = [];
        $covered = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();
            if (preg_match('/^(admin|client|nr1)\./', $name) !== 1 || ($filter !== null && ! $filter($name))) {
                continue;
            }
            $uri = $this->uriWithForeignIds($route, $foreign['records']);
            if ($uri === null) {
                continue;
            }

            $method = collect($route->methods())->reject(fn (string $m) => $m === 'HEAD')->first();
            $actor = str_starts_with($name, 'client.') ? $actors['company'] : $actors['owner'];
            $response = $this->actingAsMfa($actor)->call($method, $prefix.$uri);
            $covered++;

            $status = $response->getStatusCode();
            if (! in_array($status, [403, 404], true)) {
                $failures[] = "{$method} {$prefix}{$uri} ({$name}): {$status} ".($status >= 500 ? (string) $response->exception?->getMessage() : '');
            } elseif (str_contains($this->body($response), $foreignMarker)) {
                $failures[] = "{$method} {$prefix}{$uri} ({$name}): dado do outro inquilino na resposta";
            }
        }

        $this->assertGreaterThan($minimum, $covered, 'Varredura cobriu poucas rotas.');
        $this->assertSame([], $failures);
        $this->assertSame($before, $this->snapshot($foreign['records']), 'Registro do outro inquilino foi alterado.');
    }

    /**
     * URI da rota com os ids do mundo alheio, ou null quando a rota tem parâmetro que não é um registro semeado.
     *
     * @param  array<class-string<Model>, Model>  $records
     */
    private function uriWithForeignIds(RoutingRoute $route, array $records): ?string
    {
        $types = [];
        foreach ($route->signatureParameters(['subClass' => Model::class]) as $parameter) {
            $types[$parameter->getName()] = Reflector::getParameterClassName($parameter);
        }

        $uri = '/'.ltrim($route->uri(), '/');
        $used = false;
        foreach ($route->parameterNames() as $parameter) {
            $class = $types[$parameter] ?? null;
            $optional = str_contains($uri, '{'.$parameter.'?}');
            if ($class === null || ! isset($records[$class])) {
                if (! $optional) {
                    return null;
                }
                $uri = str_replace('/{'.$parameter.'?}', '', $uri);

                continue;
            }

            $model = $records[$class];
            $field = $route->bindingFieldFor($parameter) ?? $model->getRouteKeyName();
            $uri = (string) preg_replace('/\{'.preg_quote($parameter, '/').'(:[^}?]+)?\??\}/', (string) $model->getAttribute($field), $uri);
            $used = true;
        }

        return $used ? $uri : null;
    }

    /**
     * @param  array<class-string<Model>, Model>  $records
     * @return array<string, array<string, mixed>|null>
     */
    private function snapshot(array $records): array
    {
        $snapshot = [];
        foreach ($records as $class => $model) {
            $row = $class::withoutTenantScope()->withoutGlobalScopes()->find($model->getKey());
            $snapshot[$class] = $row?->getAttributes();
        }

        return $snapshot;
    }

    private function body(TestResponse $response): string
    {
        $base = $response->baseResponse;
        if ($base instanceof StreamedResponse) {
            return (string) $response->streamedContent();
        }
        if ($base instanceof BinaryFileResponse) {
            return (string) @file_get_contents($base->getFile()->getPathname());
        }

        return (string) $response->getContent();
    }
}
