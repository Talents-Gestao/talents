<?php

namespace Tests\Feature\Tenancy;

use App\Enums\FinanceBankAccountType;
use App\Enums\FinanceReceivableStatus;
use App\Mail\UserInvitationMail;
use App\Models\CommercialProposal;
use App\Models\Company;
use App\Models\CompanyEmployee;
use App\Models\FinanceBankAccount;
use App\Models\FinanceReceivable;
use App\Models\Module;
use App\Models\SurveyMethodVersion;
use App\Models\User;
use App\Tenancy\Concerns\BelongsToTenant;
use App\Tenancy\TenantConsistency;
use App\Tenancy\TenantDb;
use App\Tenancy\TenantManager;
use App\Tenancy\TenantMismatchException;
use App\Tenancy\TenantTables;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Reflector;
use Illuminate\Validation\Rule;
use Symfony\Component\Finder\Finder;
use Tests\Concerns\UsesPassegTenant;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * Regras do banco único por inquilino (PRD 2.7): toda tabela de dados tem tenant_key e todo modelo dela filtra
 * pelo inquilino; consultas sem Eloquent passam por TenantDb; validação, unicidades, numeração, tokens de senha,
 * fila e e-mail respeitam o inquilino.
 */
class TenantDataRulesTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;
    use UsesPassegTenant;

    /** Modelos globais, sem tenant_key (definições do sistema). */
    private const GLOBAL_MODELS = [Module::class, SurveyMethodVersion::class];

    public function test_every_data_model_uses_the_tenant_trait_and_its_table_has_the_column(): void
    {
        $problems = [];
        foreach ((new Finder)->files()->in(app_path('Models'))->name('*.php') as $file) {
            $class = 'App\\Models\\'.$file->getBasename('.php');
            if (! class_exists($class) || (new \ReflectionClass($class))->isAbstract() || ! is_subclass_of($class, Model::class)) {
                continue;
            }
            $table = (new $class)->getTable();
            $usesTrait = in_array(BelongsToTenant::class, class_uses_recursive($class), true);

            if (in_array($class, self::GLOBAL_MODELS, true)) {
                if ($usesTrait || Schema::hasColumn($table, 'tenant_key')) {
                    $problems[] = "{$class}: global não pode ter inquilino";
                }

                continue;
            }
            if (! $usesTrait) {
                $problems[] = "{$class}: sem BelongsToTenant";
            }
            if (! Schema::hasColumn($table, 'tenant_key')) {
                $problems[] = "{$table}: sem coluna tenant_key";
            }
            if (! TenantTables::has($table)) {
                $problems[] = "{$table}: fora de TenantTables";
            }
        }

        foreach (TenantTables::ALL as $table) {
            if (! Schema::hasColumn($table, 'tenant_key')) {
                $problems[] = "{$table}: em TenantTables sem a coluna";
            }
        }

        $this->assertSame([], $problems);
    }

    public function test_every_model_bound_in_a_route_is_filtered_by_tenant(): void
    {
        $unscoped = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            /** @var RoutingRoute $route */
            foreach ($route->signatureParameters(['subClass' => Model::class]) as $parameter) {
                $class = Reflector::getParameterClassName($parameter);
                if ($class === null || in_array($class, self::GLOBAL_MODELS, true)) {
                    continue;
                }
                $sql = (new $class)->resolveRouteBindingQuery((new $class)->newQuery(), 1)->toSql();
                if (! str_contains($sql, 'tenant_key')) {
                    $unscoped[$class] = $class;
                }
            }
        }

        $this->assertSame([], array_values($unscoped));
    }

    public function test_application_code_never_queries_tables_outside_the_tenant_filter(): void
    {
        $allowed = [
            'app/Tenancy/TenantDb.php',
            'app/Tenancy/Concerns/BelongsToTenant.php',
            // Só leitura, olha os dois inquilinos de propósito (tenants:check-consistency).
            'app/Tenancy/TenantConsistency.php',
            // Grava linhas do inquilino de destino com tenant_key explícito (tenants:copy-catalogs e a rotina agendada).
            'app/Tenancy/TenantCatalogCopier.php',
            // Só leitura: o SMTP do inquilino principal, usado pelo inquilino que não tem o seu (TenantMailFallbackTest).
            'app/Tenancy/TenantMailFallback.php',
            // Mão única: a Talents lista os clientes da PASSEG misturados aos próprios (CrossTenantReaderTest).
            'app/Tenancy/CrossTenantReader.php',
            // Só a chave tenant_key do registro pedido, restrita aos inquilinos de CrossTenantReader::READS, para decidir a
            // troca de contexto dos dados (TalentsActsOnPassegDataTest); a leitura em si é feita já no outro inquilino.
            'app/Tenancy/RecordTenantContext.php',
        ];
        $found = [];
        foreach ((new Finder)->files()->in(app_path())->name('*.php') as $file) {
            $relative = str_replace('\\', '/', 'app/'.$file->getRelativePathname());
            if (in_array($relative, $allowed, true)) {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            foreach (['DB::table(', 'DB::select(', 'DB::insert(', 'DB::update(', 'DB::delete(', 'DB::unprepared(', 'withoutGlobalScope', 'withoutTenantScope(', 'newQueryWithoutScopes('] as $needle) {
                if (str_contains($code, $needle)) {
                    $found[] = "{$relative}: {$needle}";
                }
            }
        }

        $this->assertSame([], $found);
    }

    public function test_only_the_access_provisioner_crosses_tenants_in_application_code(): void
    {
        // Troca de inquilino só nos pontos de sistema (contexto da requisição, fila, comandos tenants:*) e no
        // provisionamento de Acessos, o único lugar que escreve de um inquilino no outro.
        $allowed = [
            'app/Tenancy/TenantManager.php',
            'app/Tenancy/Middleware/IdentifyTenant.php',
            'app/Tenancy/TenantAccessProvisioner.php',
            'app/Providers/AppServiceProvider.php',
            // Cópia de catálogos da Talents para o inquilino (só lê a Talents, só escreve o destino).
            'app/Tenancy/TenantCatalogCopier.php',
            'app/Console/Commands/Tenants/TenantsCreateOwnerCommand.php',
            'app/Console/Commands/Tenants/TenantsRunCommand.php',
            // Clientes da PASSEG nas listas da Talents (mão única; CrossTenantReaderTest).
            'app/Tenancy/CrossTenantReader.php',
            // Ponto central da troca só dos DADOS (runData): a Talents agindo sobre registro de cliente da PASSEG
            // (TalentsActsOnPassegDataTest, TenantRecordIsolationTest).
            'app/Tenancy/RecordTenantContext.php',
            // Moldura (menu, avisos, boas-vindas) sempre avaliada no inquilino da requisição (inFrame).
            'app/Http/Middleware/HandleInertiaRequests.php',
        ];
        $found = [];
        foreach ((new Finder)->files()->in(app_path())->name('*.php') as $file) {
            $relative = str_replace('\\', '/', 'app/'.$file->getRelativePathname());
            $code = (string) file_get_contents($file->getPathname());
            if (in_array($relative, $allowed, true) || ! str_contains($code, 'TenantManager')) {
                continue;
            }
            if (preg_match('/->(run|runData|inFrame|switchTo|each)\(/', $code) === 1) {
                $found[] = $relative;
            }
        }

        $this->assertSame([], $found);
    }

    public function test_records_are_written_with_the_current_tenant_and_never_moved(): void
    {
        $talents = Company::query()->create(['name' => 'Da Talents', 'is_active' => true]);
        $passeg = $this->inPasseg(fn () => Company::query()->create(['name' => 'Da PASSEG', 'is_active' => true]));

        $this->assertSame('talents', $talents->tenant_key);
        $this->assertSame('passeg', $passeg->tenant_key);

        // tenant_key não é atribuível em massa: o valor enviado é ignorado e vale o inquilino corrente.
        $ignored = $this->inPasseg(fn () => Company::query()->create(['name' => 'Ignorada', 'is_active' => true, 'tenant_key' => 'talents']));
        $this->assertSame('passeg', $ignored->tenant_key);

        // Forçar a gravação no outro inquilino é recusado.
        $this->inPasseg(function () {
            $this->expectException(TenantMismatchException::class);
            (new Company)->forceFill(['name' => 'Forçada', 'is_active' => true, 'tenant_key' => 'talents'])->save();
        });
    }

    public function test_changing_the_tenant_of_a_record_is_refused(): void
    {
        $company = Company::query()->create(['name' => 'Da Talents', 'is_active' => true]);

        $company->update(['tenant_key' => 'passeg']);
        $this->assertSame('talents', $company->fresh()->tenant_key, 'tenant_key não é atribuível em massa.');

        $this->expectException(TenantMismatchException::class);
        $company->forceFill(['tenant_key' => 'passeg'])->save();
    }

    public function test_every_child_has_the_same_tenant_as_its_parent(): void
    {
        // Os dois lados com dados encadeados (empresa → campanha → template, colaborador, usuário, conta → receita).
        $build = function (string $label): void {
            $fixture = $this->createSurveyFixture(['title' => "Campanha {$label}"]);
            $owner = User::factory()->talentsOwner()->create();
            User::factory()->companyAdmin($fixture->company->id)->create(['company_id' => $fixture->company->id]);
            CompanyEmployee::query()->create(['company_id' => $fixture->company->id, 'name' => "Colaborador {$label}", 'email' => strtolower($label).'@iso.test', 'is_active' => true]);
            $account = FinanceBankAccount::query()->create(['name' => "Conta {$label}", 'type' => FinanceBankAccountType::Checking, 'initial_balance_cents' => 0, 'is_active' => true]);
            FinanceReceivable::query()->create([
                'title' => "Receita {$label}", 'amount_cents' => 100, 'due_date' => now()->toDateString(),
                'status' => FinanceReceivableStatus::Pending, 'bank_account_id' => $account->id, 'created_by' => $owner->id,
            ]);
        };
        $build('Talents');
        $this->inPasseg(fn () => $build('PASSEG'));

        $this->assertGreaterThan(100, count(TenantConsistency::relations()));
        $this->assertSame([], TenantConsistency::mismatches());
        $this->artisan('tenants:check-consistency')->assertSuccessful();

        // Um filho pendurado no pai do outro lado é apontado.
        $passegCompany = (int) DB::table('companies')->where('tenant_key', 'passeg')->value('id');
        DB::table('company_employees')->where('tenant_key', 'talents')->update(['company_id' => $passegCompany]);

        $this->assertContains(
            ['table' => 'company_employees', 'column' => 'company_id', 'parent' => 'companies', 'rows' => 1],
            TenantConsistency::mismatches(),
        );
        $this->artisan('tenants:check-consistency')->assertFailed();
    }

    public function test_tenant_db_filters_raw_queries(): void
    {
        Company::query()->create(['name' => 'Da Talents', 'is_active' => true]);
        $this->inPasseg(fn () => Company::query()->create(['name' => 'Da PASSEG', 'is_active' => true]));

        $this->assertSame(['Da Talents'], TenantDb::table('companies')->pluck('name')->all());
        $this->assertSame(['Da PASSEG'], $this->inPasseg(fn () => TenantDb::table('companies as c')->pluck('c.name')->all()));
        $this->assertSame(2, DB::table('companies')->count());
    }

    public function test_exists_and_unique_rules_follow_the_tenant(): void
    {
        $talentsCompany = Company::query()->create(['name' => 'Da Talents', 'is_active' => true]);
        User::factory()->create(['email' => 'mesmo@iso.test']);

        $this->inPasseg(function () use ($talentsCompany) {
            // Id da Talents não «existe» na PASSEG (string e Rule::exists).
            $this->assertTrue(Validator::make(['c' => $talentsCompany->id], ['c' => 'exists:companies,id'])->fails());
            $this->assertTrue(Validator::make(['c' => $talentsCompany->id], ['c' => [Rule::exists('companies', 'id')]])->fails());

            // O mesmo e-mail é livre na PASSEG.
            $this->assertTrue(Validator::make(['e' => 'mesmo@iso.test'], ['e' => 'unique:users,email'])->passes());
            $this->assertTrue(Validator::make(['e' => 'mesmo@iso.test'], ['e' => [Rule::unique(User::class, 'email')]])->passes());
            User::factory()->create(['email' => 'mesmo@iso.test']);
            $this->assertTrue(Validator::make(['e' => 'mesmo@iso.test'], ['e' => 'unique:users,email'])->fails());
        });

        $this->assertTrue(Validator::make(['c' => $talentsCompany->id], ['c' => 'exists:companies,id'])->passes());
    }

    public function test_same_cnpj_and_same_portal_slug_exist_on_both_sides(): void
    {
        $data = ['name' => 'PASSEG', 'cnpj' => '12.345.678/0001-90', 'is_active' => true, 'portal_slug' => 'passeg', 'portal_enabled' => true];
        Company::query()->create($data);
        $this->inPasseg(fn () => Company::query()->create($data));

        $this->assertSame(2, DB::table('companies')->where('cnpj', '12.345.678/0001-90')->count());
        $this->get('/entrar/passeg')->assertOk();
        $this->get('/passeg/entrar/passeg')->assertOk();
    }

    public function test_proposal_numbering_is_independent_per_tenant(): void
    {
        foreach ([1, 2] as $n) {
            CommercialProposal::query()->create(['code' => CommercialProposal::nextCode(), 'client_name' => "T{$n}", 'is_closed' => false, 'total_final_cents' => 0]);
        }

        $first = $this->inPasseg(fn () => CommercialProposal::nextCode());

        $this->assertSame('PROP-'.now()->format('Y').'-0001', $first);
        $this->assertSame('PROP-'.now()->format('Y').'-0003', CommercialProposal::nextCode());
        $this->inPasseg(fn () => CommercialProposal::query()->create(['code' => $first, 'client_name' => 'P1', 'is_closed' => false, 'total_final_cents' => 0]));
        $this->assertSame(2, DB::table('commercial_proposals')->where('code', $first)->count());
    }

    public function test_password_tokens_are_per_tenant_for_the_same_email(): void
    {
        $talentsUser = User::factory()->create(['email' => 'mesmo@iso.test']);
        $passegUser = $this->inPasseg(fn () => User::factory()->create(['email' => 'mesmo@iso.test']));

        $talentsToken = Password::broker()->createToken($talentsUser);
        $passegToken = $this->inPasseg(fn () => Password::broker('invitations')->createToken($passegUser));

        $this->assertSame(2, DB::table('password_reset_tokens')->where('email', 'mesmo@iso.test')->count());
        $this->assertTrue(Password::broker()->tokenExists($talentsUser, $talentsToken));
        $this->assertFalse(Password::broker()->tokenExists($talentsUser, $passegToken));
        $this->assertTrue($this->inPasseg(fn () => Password::broker('invitations')->tokenExists($passegUser, $passegToken)));
        $this->assertFalse($this->inPasseg(fn () => Password::broker('invitations')->tokenExists($passegUser, $talentsToken)));
    }

    public function test_queued_job_sees_only_the_data_of_the_tenant_that_dispatched_it(): void
    {
        Company::query()->create(['name' => 'Da Talents', 'is_active' => true]);
        $this->inPasseg(fn () => Company::query()->create(['name' => 'Da PASSEG', 'is_active' => true]));
        ListCompaniesJob::$seen = [];

        // Como o worker: payload montado onde o job foi despachado, executado por um processo que está na Talents.
        $this->runLikeTheWorker(new ListCompaniesJob, inPasseg: true);
        $this->runLikeTheWorker(new ListCompaniesJob, inPasseg: false);

        $this->assertSame([['passeg', ['Da PASSEG']], ['talents', ['Da Talents']]], ListCompaniesJob::$seen);
    }

    public function test_job_dispatched_inside_a_tenant_carries_that_tenant(): void
    {
        config(['queue.default' => 'database']);
        $tenants = app(TenantManager::class);

        // Arrow function devolve o PendingDispatch para fora do run(): o job tem de sair com o inquilino do run().
        $tenants->run('passeg', fn () => ListCompaniesJob::dispatch());
        $tenants->each(function (): void {
            ListCompaniesJob::dispatch();
        });

        // each() percorre talents e depois passeg (ordem do config).
        $this->assertSame(
            ['passeg', 'talents', 'passeg'],
            DB::table('jobs')->orderBy('id')->pluck('payload')->map(fn (string $payload) => json_decode($payload, true)['tenant'])->all(),
        );
    }

    public function test_queued_email_goes_out_with_the_brand_of_its_tenant(): void
    {
        $sent = [];
        Event::listen(MessageSending::class, function (MessageSending $event) use (&$sent) {
            $sent[] = [$event->message->getFrom()[0]->getName(), (string) $event->message->getHtmlBody()];
        });

        $mailable = $this->inPasseg(fn () => (new UserInvitationMail(User::factory()->create(), null, url('/reset-password/x')))->to('alguem@cliente.test'));
        $this->runLikeTheWorker(new SendQueuedMailable($mailable), inPasseg: true);

        $this->assertCount(1, $sent);
        [$from, $html] = $sent[0];
        $this->assertSame('PASSEG - NR-1', $from);
        $this->assertStringContainsString('/passeg/reset-password/x', $html);
        $this->assertStringNotContainsString('Talents', $html);
        $this->assertSame('talents', app(TenantManager::class)->current()->key);
    }

    private function runLikeTheWorker(object $command, bool $inPasseg): void
    {
        $queue = app('queue')->connection('sync');
        $createPayload = new \ReflectionMethod($queue, 'createPayload');
        $make = fn () => $createPayload->invoke($queue, $command, 'default');
        $payload = $inPasseg ? $this->inPasseg($make) : $make();

        $job = new SyncJob(app(), $payload, 'sync', 'default');
        event(new JobProcessing('sync', $job));
        $job->fire();
        app(TenantManager::class)->switchTo('talents');
    }
}

class ListCompaniesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    /** @var list<array{0: string, 1: list<string>}> */
    public static array $seen = [];

    public function handle(TenantManager $tenants): void
    {
        self::$seen[] = [$tenants->current()->key, Company::query()->pluck('name')->all()];
    }
}
