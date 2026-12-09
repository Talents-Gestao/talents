<?php

namespace Tests\Feature\Tenancy;

use App\Mail\UserInvitationMail;
use App\Models\Company;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Isolamento entre a Talents (inquilino padrão, na raiz) e a PASSEG (/passeg), no banco único com tenant_key:
 * login, sessão, dados, cache, disco, chave, URLs, fila, landing e /entrar/passeg.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    public function test_same_email_has_separate_accounts_and_passwords(): void
    {
        User::factory()->superAdmin()->create(['email' => 'ana@exemplo.com', 'password' => bcrypt('senha-talents')]);
        $this->inPasseg(fn () => User::factory()->superAdmin()->create(['email' => 'ana@exemplo.com', 'password' => bcrypt('senha-passeg')]));

        // Senha da Talents não entra na PASSEG.
        $refused = $this->post('/passeg/login', ['email' => 'ana@exemplo.com', 'password' => 'senha-talents']);
        $this->assertStringNotContainsString('/admin', (string) $refused->headers->get('Location'));

        // Senha da PASSEG entra na PASSEG e cai no admin dela (/passeg/...), na primeira tela de lá (Clientes).
        $response = $this->post('/passeg/login', ['email' => 'ana@exemplo.com', 'password' => 'senha-passeg']);
        $this->assertSame($this->base().'/passeg/admin/companies', (string) $response->headers->get('Location'));
    }

    public function test_passeg_password_does_not_open_talents(): void
    {
        $this->inPasseg(fn () => User::factory()->superAdmin()->create(['email' => 'bia@exemplo.com', 'password' => bcrypt('senha-passeg')]));

        $response = $this->post('/login', ['email' => 'bia@exemplo.com', 'password' => 'senha-passeg']);
        $this->assertStringNotContainsString('/admin', (string) $response->headers->get('Location'));
        $this->assertGuest();
    }

    public function test_talents_session_is_not_accepted_in_passeg(): void
    {
        $talentsOwner = User::factory()->talentsOwner()->create();

        $response = $this->actingAs($talentsOwner)->get('/passeg/admin/dashboard');
        $response->assertRedirect();
        $this->assertStringStartsWith($this->base().'/passeg/', (string) $response->headers->get('Location'));
        $this->assertStringNotContainsString('dashboard', (string) $response->headers->get('Location'));
    }

    public function test_passeg_session_is_not_accepted_in_talents(): void
    {
        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->create());

        $response = $this->actingAs($passegOwner)->get('/admin/dashboard');
        $response->assertRedirect();
        $this->assertStringNotContainsString('/passeg', (string) $response->headers->get('Location'));
        $this->assertStringNotContainsString('dashboard', (string) $response->headers->get('Location'));
    }

    public function test_passeg_owner_reaches_own_admin(): void
    {
        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->create());

        $this->actingAs($passegOwner)->get('/passeg/admin/companies')->assertOk();
    }

    public function test_data_is_seen_only_in_its_own_tenant(): void
    {
        Company::query()->create(['is_active' => true, 'name' => 'Cliente da Talents']);
        $this->inPasseg(fn () => Company::query()->create(['is_active' => true, 'name' => 'Cliente da PASSEG']));

        $this->assertSame(['Cliente da Talents'], Company::query()->pluck('name')->all());
        $this->assertSame(['Cliente da PASSEG'], $this->inPasseg(fn () => Company::query()->pluck('name')->all()));

        // Banco único: as duas linhas estão na mesma tabela, cada uma com o seu inquilino.
        $this->assertSame(
            ['Cliente da PASSEG' => 'passeg', 'Cliente da Talents' => 'talents'],
            DB::table('companies')->orderBy('name')->pluck('tenant_key', 'name')->all(),
        );
    }

    public function test_passeg_admin_lists_only_passeg_companies(): void
    {
        Company::query()->create(['is_active' => true, 'name' => 'Cliente da Talents']);
        $passegOwner = $this->inPasseg(function () {
            Company::query()->create(['is_active' => true, 'name' => 'Cliente da PASSEG']);

            return User::factory()->talentsOwner()->create();
        });

        $response = $this->actingAs($passegOwner)->get('/passeg/admin/companies');
        $response->assertOk();
        $response->assertSee('Cliente da PASSEG');
        $response->assertDontSee('Cliente da Talents');
    }

    public function test_context_switches_cache_disk_cookie_and_key_on_the_same_database(): void
    {
        $talents = [
            'connection' => DB::getDefaultConnection(),
            'cache_prefix' => Cache::getPrefix(),
            'cookie' => config('session.cookie'),
            'path' => config('session.path'),
            'disk' => Storage::disk('local')->path('x.txt'),
            'key' => config('app.key'),
        ];

        $passeg = $this->inPasseg(fn () => [
            'connection' => DB::getDefaultConnection(),
            'cache_prefix' => Cache::getPrefix(),
            'cookie' => config('session.cookie'),
            'path' => config('session.path'),
            'disk' => Storage::disk('local')->path('x.txt'),
            'key' => config('app.key'),
        ]);

        $this->assertSame($talents['connection'], $passeg['connection']);
        $this->assertNotSame($talents['cache_prefix'], $passeg['cache_prefix']);
        $this->assertNotSame($talents['cookie'], $passeg['cookie']);
        $this->assertSame('/passeg', $passeg['path']);
        $this->assertStringContainsString('tenants'.DIRECTORY_SEPARATOR.'passeg', str_replace('/', DIRECTORY_SEPARATOR, $passeg['disk']));
        $this->assertNotSame($talents['disk'], $passeg['disk']);
        $this->assertNotSame($talents['key'], $passeg['key']);

        // De volta ao padrão, tudo como antes.
        $this->assertSame($talents['connection'], DB::getDefaultConnection());
        $this->assertSame($talents['key'], config('app.key'));
        $this->assertSame($talents['disk'], Storage::disk('local')->path('x.txt'));
    }

    public function test_cache_written_in_one_tenant_is_not_read_by_the_other(): void
    {
        Cache::put('painel', 'talents', 60);
        $this->inPasseg(fn () => Cache::put('painel', 'passeg', 60));

        $this->assertSame('talents', Cache::get('painel'));
        $this->assertSame('passeg', $this->inPasseg(fn () => Cache::get('painel')));
    }

    public function test_value_encrypted_by_talents_does_not_decrypt_in_passeg(): void
    {
        $cipher = Crypt::encryptString('segredo');

        $this->expectException(DecryptException::class);
        $this->inPasseg(fn () => Crypt::decryptString($cipher));
    }

    public function test_urls_generated_in_passeg_carry_the_prefix(): void
    {
        $this->assertSame($this->base().'/login', route('login'));
        $this->assertSame($this->base().'/passeg/login', $this->inPasseg(fn () => route('login')));
        $this->assertSame($this->base().'/passeg/admin/companies', $this->inPasseg(fn () => url('/admin/companies')));
    }

    public function test_relative_routes_and_assets_in_passeg(): void
    {
        $this->assertSame('/login', route('login', absolute: false));
        $this->assertSame('/passeg/login', $this->inPasseg(fn () => route('login', absolute: false)));
        // Assets ficam na raiz do domínio.
        $this->assertSame($this->base().'/images/logo.png', $this->inPasseg(fn () => asset('images/logo.png')));
    }

    public function test_relative_route_inside_passeg_request_keeps_prefix(): void
    {
        Route::middleware('web')->get('/__tenant-probe', fn () => response()->json([
            'relative' => route('login', absolute: false),
            'absolute' => route('login'),
        ]));

        $this->get('/passeg/__tenant-probe')->assertExactJson([
            'relative' => '/passeg/login',
            'absolute' => $this->base().'/passeg/login',
        ]);
        $this->get('/__tenant-probe')->assertExactJson([
            'relative' => '/login',
            'absolute' => $this->base().'/login',
        ]);
    }

    public function test_job_runs_in_the_tenant_that_dispatched_it(): void
    {
        RecordTenantJob::$seen = [];
        $queue = app('queue')->connection('sync');
        $createPayload = new \ReflectionMethod($queue, 'createPayload');

        // Payload montado no contexto da PASSEG; executado por um worker que está no padrão.
        $payload = $this->inPasseg(fn () => $createPayload->invoke($queue, new RecordTenantJob, 'default'));
        $this->assertSame('passeg', json_decode($payload, true)['tenant']);

        $job = new SyncJob(app(), $payload, 'sync', 'default');
        event(new JobProcessing('sync', $job));
        $job->fire();

        $this->assertSame([['tenant' => 'passeg', 'connection' => DB::getDefaultConnection()]], RecordTenantJob::$seen);
        app(TenantManager::class)->switchTo('talents');
    }

    public function test_job_without_tenant_fails_instead_of_running_in_talents(): void
    {
        RecordTenantJob::$seen = [];

        foreach ([null, 'inexistente'] as $tenant) {
            $payload = ['job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => ['command' => serialize(new RecordTenantJob)]];
            if ($tenant !== null) {
                $payload['tenant'] = $tenant;
            }
            $job = new SyncJob(app(), (string) json_encode($payload), 'sync', 'default');

            try {
                event(new JobProcessing('sync', $job));
                $this->fail('Job sem inquilino válido não pode rodar.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('Job sem inquilino válido', $e->getMessage());
            }
        }

        $this->assertSame([], RecordTenantJob::$seen);
    }

    public function test_landing_is_talents_only(): void
    {
        $this->get('/passeg')->assertRedirect($this->base().'/passeg/dashboard');
        $this->get('/passeg/nr-1')->assertNotFound();
        $this->post('/passeg/interesse', [])->assertNotFound();
        $this->get('/passeg/login')->assertOk();
    }

    public function test_passeg_root_leads_to_login_without_session(): void
    {
        // Raiz com e sem barra: vai ao painel (resolvido antes do roteador, também com route:cache).
        $this->get('/passeg')->assertRedirect($this->base().'/passeg/dashboard');
        $this->get('/passeg/')->assertRedirect($this->base().'/passeg/dashboard');

        // Sem sessão, o painel leva ao login da PASSEG.
        $this->get('/passeg/dashboard')->assertRedirect($this->base().'/passeg/login');
    }

    public function test_passeg_root_leads_to_the_panel_with_session(): void
    {
        $owner = $this->inPasseg(fn () => User::factory()->talentsOwner()->create());

        $this->actingAs($owner)->get('/passeg')->assertRedirect($this->base().'/passeg/dashboard');
        $this->actingAs($owner)->get('/passeg/dashboard')->assertRedirect($this->base().'/passeg/admin/companies');
    }

    public function test_talents_portal_for_passeg_client_stays_in_talents(): void
    {
        Company::query()->create(['is_active' => true,
            'name' => 'PASSEG (cliente da Talents)',
            'portal_slug' => 'passeg',
            'portal_enabled' => true,
        ]);

        $this->get('/entrar/passeg')->assertOk();
        // No inquilino PASSEG não há empresa com esse slug: o portal da Talents não aparece lá.
        $this->get('/passeg/entrar/passeg')->assertNotFound();
    }

    public function test_create_owner_command_creates_owner_only_in_passeg(): void
    {
        Mail::fake();

        $this->artisan('tenants:create-owner', ['tenant' => 'passeg', '--name' => 'Dona PASSEG', '--email' => 'dona@passeg.test'])
            ->assertSuccessful();

        $this->assertFalse(User::query()->where('email', 'dona@passeg.test')->exists());
        $this->assertDatabaseHas('users', ['email' => 'dona@passeg.test', 'tenant_key' => 'passeg']);
        $owner = $this->inPasseg(fn () => User::query()->where('email', 'dona@passeg.test')->first());
        $this->assertNotNull($owner);
        $this->assertTrue($this->inPasseg(fn () => $owner->fresh()->isOwner()));

        Mail::assertSent(UserInvitationMail::class, fn (UserInvitationMail $mail) => str_starts_with($mail->resetPasswordUrl, $this->base().'/passeg/'));
    }

    private function base(): string
    {
        return rtrim((string) config('app.url'), '/');
    }
}

class RecordTenantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    /** @var list<array{tenant: string, connection: string}> */
    public static array $seen = [];

    public function handle(TenantManager $tenants): void
    {
        self::$seen[] = ['tenant' => $tenants->current()->key, 'connection' => DB::getDefaultConnection()];
    }
}
