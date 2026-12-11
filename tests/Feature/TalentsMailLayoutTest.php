<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\WorkspaceType;
use App\Http\Controllers\Dev\MailPreviewController;
use App\Mail\Nr1NoticeMail;
use App\Models\Company;
use App\Models\CompanyNotice;
use App\Models\MailSetting;
use App\Models\Nr1Opportunity;
use App\Models\Survey;
use App\Models\User;
use App\Support\Mail\MailPreviewSamples;
use App\Support\WorkspaceManager;
use Database\Seeders\Nr1DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Layout único dos e-mails do Talents: todos os Mailables renderizam HTML (no layout comum, compatível com clientes de
 * e-mail) e texto sem erro; o aviso de orçamento do NR-1 traz empresa, CNPJ, campanha e o link direto para a tela; a
 * pré-visualização só existe em ambiente local.
 */
class TalentsMailLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_mailable_has_a_sample_and_renders_html_and_text_in_the_shared_layout(): void
    {
        $samples = MailPreviewSamples::mailables();
        $covered = collect($samples)->map(fn (array $sample) => get_class(($sample['make'])()))->unique()->values();
        $mailables = collect(glob(app_path('Mail/*.php')))->map(fn (string $file) => 'App\\Mail\\'.basename($file, '.php'))->sort()->values();
        $this->assertCount(12, $mailables); // ExternalReviewerInvitationMail saiu com a revisão externa (04/12/2026).
        $this->assertSame($mailables->all(), $covered->sort()->values()->all(), 'Todo Mailable tem exemplo na pré-visualização.');

        foreach ($samples as $key => $sample) {
            $mailable = ($sample['make'])();
            $content = $mailable->content();
            $this->assertNotNull($content->html, "{$key}: sem versão HTML");
            $this->assertNotNull($content->text, "{$key}: sem versão texto (multipart)");

            $html = $mailable->render();
            $this->assertStringContainsString('<table role="presentation"', $html, $key);
            $this->assertStringContainsString('src="'.url('mail/talents-branco.png').'"', $html, $key);
            $this->assertStringContainsString('bgcolor="#542168"', $html, $key);
            $this->assertStringContainsString('alt="Talents"', $html, $key);
            $this->assertStringContainsString('Talents Gestão de Pessoas', $html, $key);
            $this->assertStringContainsString('max-width: 600px', $html, $key);
            $this->assertStringContainsString('Arial, Helvetica, sans-serif', $html, $key);
            foreach (['display: flex', 'display:flex', 'display: grid', 'data:image', '<style>body', 'class="'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $html, "{$key}: «{$forbidden}» não é compatível com clientes de e-mail");
            }

            $this->assertNotSame('', trim(MailPreviewSamples::renderText($mailable)), "{$key}: texto vazio");
        }
    }

    public function test_buttons_are_outlook_proof_and_keep_the_link_in_text(): void
    {
        $html = (MailPreviewSamples::all()['user-invitation']['make'])()->render();

        $this->assertStringContainsString('<v:roundrect', $html);
        $this->assertStringContainsString('Se o botão não funcionar, copie e cole este link no navegador', $html);
        // VML (Outlook), botão, e o link em texto abaixo (href + texto visível).
        $this->assertSame(4, substr_count($html, url('/reset-password/exemplo')));
    }

    public function test_subjects_drop_the_duplicated_talents_suffix_when_the_sender_is_talents(): void
    {
        config(['mail.from.name' => 'Talents']);
        $mfa = (MailPreviewSamples::all()['mfa-reset']['make'])();
        $this->assertSame('Sua verificação em duas etapas foi resetada', $mfa->envelope()->subject);
        $this->assertSame('Nova solicitação de proposta', (MailPreviewSamples::all()['nr1-notice-orcamento']['make'])()->envelope()->subject);

        config(['mail.from.name' => 'Sistema']);
        $this->assertSame('Sua verificação em duas etapas foi resetada — Talents', $mfa->envelope()->subject);
    }

    public function test_quote_notice_email_has_company_campaign_and_a_direct_link(): void
    {
        $this->seed(Nr1DemoSeeder::class);
        $company = Company::query()->where('name', Nr1DemoSeeder::COMPANY)->firstOrFail();
        $survey = Survey::query()->where('company_id', $company->id)->where('title', 'Campanha 2026')->firstOrFail();
        $companyAdmin = User::query()->where('email', 'demo-rh@demo-nr1.local')->firstOrFail();
        Nr1Opportunity::query()->where('origin', Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE)->delete();
        CompanyNotice::query()->delete();
        MailSetting::query()->create([
            'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'username' => 'user', 'password' => 'secret-password',
            'from_address' => 'avisos@example.com', 'from_name' => 'Talents', 'is_enabled' => true,
        ]);
        Mail::fake();

        $this->actingAs($companyAdmin)
            ->from(route('nr1.plano-de-acao', ['campanha' => $survey->id]))
            ->post(route('client.surveys.action-plan.quote', $survey->id));

        $direct = route('nr1.plano-de-acao', ['empresa' => $company->id, 'campanha' => $survey->id]);
        $sent = null;
        Mail::assertSent(Nr1NoticeMail::class, function (Nr1NoticeMail $mail) use (&$sent) {
            if (($mail->details['heading'] ?? null) !== 'Nova solicitação de orçamento') {
                return false;
            }
            $sent = $mail;

            return true;
        });

        $html = $sent->render();
        $this->assertStringContainsString('Nova solicitação de orçamento', $html);
        $this->assertStringContainsString('<strong>'.e($company->name).'</strong> solicitou orçamento das medidas do plano de ação.', $html);
        $this->assertStringContainsString('Dados da solicitação', $html);
        foreach (['Empresa', 'CNPJ', 'Solicitante', 'E-mail', 'Campanha', 'Data/hora'] as $label) {
            $this->assertStringContainsString('>'.$label.'</td>', $html);
        }
        $this->assertStringContainsString(e($company->cnpj), $html);
        $this->assertStringContainsString('Campanha 2026', $html);
        $this->assertStringContainsString('demo-rh@demo-nr1.local', $html);
        $this->assertStringContainsString('Ver solicitação', $html);
        $this->assertStringContainsString(e($direct), $html, 'link direto para a tela, não só para /login');

        $text = MailPreviewSamples::renderText($sent);
        $this->assertStringContainsString($company->name, $text);
        $this->assertStringContainsString('Campanha 2026', $text);
        $this->assertStringContainsString($direct, $text);
    }

    public function test_login_returns_to_the_direct_link_of_the_same_environment(): void
    {
        $this->seed(Nr1DemoSeeder::class);
        $owner = User::query()->where('email', 'demo-owner@talents.local')->firstOrFail();
        $talents = $owner->workspaces()->where('workspace_type', WorkspaceType::Talents)->firstOrFail();

        // Só caminho relativo interno do mesmo ambiente.
        $this->assertTrue(WorkspaceManager::intendedFits($talents, '/nr1/plano-de-acao?empresa=1&campanha=2'));
        $this->assertTrue(WorkspaceManager::intendedFits($talents, '/admin/interessados-landing'));
        $this->assertFalse(WorkspaceManager::intendedFits($talents, '/client/dashboard'), 'outro ambiente');
        $this->assertFalse(WorkspaceManager::intendedFits($talents, '/nr1x'), 'prefixo parecido');

        // Nada que um navegador possa levar para fora: URL absoluta, "//", "\", esquema, "http" colado, controle.
        foreach ([
            url('/nr1/parecer'),
            'https://outro-site.example/nr1/parecer',
            'http://outro-site.example/admin',
            '//outro-site.example/nr1/parecer',
            '///outro-site.example/nr1',
            '/\\outro-site.example/nr1',
            '\\\\outro-site.example\\nr1',
            '/nr1\\..\\..\\outro',
            'javascript:alert(1)',
            '/javascript:alert(1)',
            'data:text/html,oi',
            '/http://outro-site.example',
            '/https:outro-site.example',
            'nr1/parecer',
            "/nr1/parecer\r\nLocation: https://outro-site.example",
            "/nr1/\tparecer",
        ] as $unsafe) {
            $this->assertFalse(WorkspaceManager::intendedFits($talents, $unsafe), "aceitou {$unsafe}");
        }

        // A URL absoluta do PRÓPRIO sistema (como o Laravel guarda) vira caminho relativo; a de outro host, não.
        $root = 'http://localhost:8080';
        $this->assertSame('/nr1/parecer?campanha=2', WorkspaceManager::internalPath($root.'/nr1/parecer?campanha=2', $root));
        $this->assertSame('/?x=1', WorkspaceManager::internalPath($root.'?x=1', $root));
        $this->assertNull(WorkspaceManager::internalPath('http://localhost:8080.outro-site.example/nr1', $root));
        $this->assertNull(WorkspaceManager::internalPath('https://localhost:8080/nr1', $root), 'outro esquema');
        $this->assertNull(WorkspaceManager::internalPath($root.'//outro-site.example/nr1', $root));
        $this->assertNull(WorkspaceManager::internalPath($root.'/\\outro-site.example', $root));
    }

    public function test_login_flow_lands_on_the_internal_link_and_never_on_an_external_one(): void
    {
        $user = User::factory()->talentsOwner()->create();

        // Sem sessão, o link do e-mail leva ao login; depois de entrar, a pessoa cai no link (caminho relativo).
        $this->get('/nr1/oportunidades')->assertRedirect(route('login'));
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(url('/nr1/oportunidades'));
        $this->assertSame('/nr1/oportunidades', session('url.intended') ?? '/nr1/oportunidades');
        auth()->logout();

        // Destino externo plantado na sessão é descartado: vai para a home do ambiente.
        foreach (['https://outro-site.example/nr1/oportunidades', '//outro-site.example/nr1', '/\\outro-site.example'] as $external) {
            $this->flushSession();
            $response = $this->withSession(['url.intended' => $external])
                ->post(route('login'), ['email' => $user->email, 'password' => 'password']);
            $location = (string) $response->headers->get('Location');
            $this->assertStringStartsWith(url('/'), $location, "redirecionou para fora com {$external}");
            $this->assertStringNotContainsString('outro-site', $location);
            auth()->logout();
        }
    }

    public function test_preview_routes_exist_only_in_local(): void
    {
        // As rotas só são registradas com APP_ENV=local (a guarda fica no arquivo de rotas).
        $routes = (string) file_get_contents(base_path('routes/web.php'));
        $this->assertMatchesRegularExpression("~if \(app\(\)->environment\('local'\)\) \{\s*Route::get\('/dev/mail-preview'~", $routes);
        $this->assertSame(app()->environment('local'), Route::has('dev.mail-preview.show'));

        // Fora do local, mesmo que a rota exista (cache antigo), o controller recusa com 404.
        $this->app->detectEnvironment(fn () => 'production');
        $controller = app(MailPreviewController::class);
        foreach ([fn () => $controller->index(), fn () => $controller->show(request(), 'nr1-notice-orcamento')] as $call) {
            try {
                $call();
                $this->fail('A pré-visualização respondeu fora do ambiente local.');
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_preview_renders_every_sample_in_local(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $controller = app(MailPreviewController::class);

        $this->assertStringContainsString('nr1-notice-orcamento', $controller->index()->getContent());
        foreach (array_keys(MailPreviewSamples::all()) as $key) {
            $this->assertStringContainsString('Talents Gestão de Pessoas', $controller->show(request(), $key)->getContent(), $key);
            $text = $controller->show(Request::create('/', 'GET', ['formato' => 'texto']), $key);
            $this->assertStringStartsWith('text/plain', (string) $text->headers->get('Content-Type'), $key);
        }
    }
}
