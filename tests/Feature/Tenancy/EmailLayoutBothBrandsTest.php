<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Support\Mail\MailPreviewSamples;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Todos os e-mails, nas duas marcas, no layout único: barra e logo do inquilino, links e dados críticos preservados,
 * versão em texto com a mesma estrutura e nenhuma view com layout próprio.
 */
class EmailLayoutBothBrandsTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    /** O que cada exemplo precisa continuar levando, no HTML e no texto. */
    private const CRITICAL = [
        'user-invitation' => ['/reset-password/exemplo', 'ana.souza@exemplo.com.br'],
        'user-invitation-reset' => ['/reset-password/exemplo', 'ana.souza@exemplo.com.br'],
        'company-admin-invitation' => ['/reset-password/exemplo', 'Companhia Exemplo'],
        'company-admin-added' => ['/login', 'Companhia Exemplo'],
        'client-evaluation-invitation' => ['token-exemplo', '/20'],
        'complaint-reporter-notification' => ['token-exemplo', 'DEN-2026-00042'],
        'feedback-signature-invitation' => ['token-exemplo'],
        'hiring-communication' => ['Analista de RH'],
        'hiring-followup-invitation' => ['/acompanhamento/exemplo'],
        'landing-interest' => ['(11) 99999-0000'],
        'mfa-reset' => ['Carla Admin', '/login'],
        'mfa-security' => ['200.100.50.25', '/login'],
        'nr1-notice-orcamento' => ['/nr1/plano-de-acao', '11.222.333/0001-81'],
        'nr1-notice-relatorio' => ['NR1-2026-0007', '/nr1/parecer'],
        'nr1-notice-oportunidade' => ['/nr1/oportunidades'],
        'task-assigned' => ['/client/tarefas/7', 'Revisar contrato'],
        'task-mention' => ['/client/tarefas/7', 'Pode conferir'],
        'task-due' => ['/client/tarefas/7', '15/12/2026'],
        'password-reset' => ['/reset-password/token-exemplo'],
        'verify-email' => ['/verify-email/1/', 'signature='],
        'smtp-test' => ['teste das configurações SMTP'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_every_email_renders_in_the_talents_brand(): void
    {
        $this->assertBrand('#542168', url('mail/talents-branco.png'), 'Talents', 'Talents Gestão de Pessoas');
        Mail::assertNothingSent();
    }

    public function test_every_email_renders_in_the_passeg_brand(): void
    {
        $this->inPasseg(function (): void {
            $this->assertBrand('#F4F6FA', asset('mail/passeg.png'), 'PASSEG', 'PASSEG Segurança e Medicina do Trabalho');
            $html = MailPreviewSamples::renderHtml((MailPreviewSamples::all()['task-assigned']['make'])());
            $this->assertStringContainsString('background-color: #1b2a4a', strtolower($html), 'botão na cor da PASSEG');

            foreach (['password-reset', 'verify-email'] as $key) {
                $message = (MailPreviewSamples::all()[$key]['make'])();
                $this->assertStringNotContainsString('Talents', MailPreviewSamples::renderHtml($message), $key);
                $this->assertStringNotContainsString('Talents', MailPreviewSamples::renderText($message), $key);
            }
        });
    }

    public function test_framework_notifications_keep_class_and_use_the_layout(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $message = $notification->toMail($user);
            $this->assertSame(['mail.notification', 'mail.notification-text'], $message->view);
            $this->assertStringContainsString('/reset-password/'.$notification->token, $message->actionUrl);

            return true;
        });
        $this->assertSame(['mail.notification', 'mail.notification-text'], (new VerifyEmail)->toMail($user)->view);
    }

    public function test_no_email_has_its_own_layout(): void
    {
        $views = glob(resource_path('views/mail/*.blade.php'));
        $this->assertNotEmpty($views);

        foreach ($views as $file) {
            $source = (string) file_get_contents($file);
            $name = basename($file);
            $component = str_ends_with($name, '-text.blade.php') ? '<x-email.plain>' : '<x-email.layout';

            $this->assertStringContainsString($component, $source, "{$name}: fora do layout base");
            foreach (['<!DOCTYPE', '<html', '<body', '<style', '<table'] as $own) {
                $this->assertStringNotContainsStringIgnoringCase($own, $source, "{$name}: layout próprio");
            }
        }

        // Nenhum e-mail montado fora das views: texto cru, template markdown do framework ou MailMessage sem view.
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $source = (string) file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression('/Mail::(raw|html|plain)\(|->markdown\(|markdown:/', $source, $file->getFilename());
        }
        foreach (glob(app_path('Notifications/*.php')) as $file) {
            $this->assertStringContainsString("->view(['mail.notification', 'mail.notification-text'])", (string) file_get_contents($file), basename($file));
        }
    }

    private function assertBrand(string $bar, string $logo, string $name, string $legalName): void
    {
        $samples = MailPreviewSamples::all();
        $this->assertSame([], array_diff(array_keys($samples), array_keys(self::CRITICAL)), 'Todo exemplo tem dado crítico declarado.');

        foreach ($samples as $key => $sample) {
            $mailable = ($sample['make'])();
            $html = MailPreviewSamples::renderHtml($mailable);
            $text = MailPreviewSamples::renderText($mailable);

            $this->assertSame(1, substr_count($html, 'data-email="bar"'), $key);
            $this->assertStringContainsString('bgcolor="'.$bar.'"', $html, $key);
            $this->assertStringContainsString('src="'.$logo.'"', $html, $key);
            $this->assertStringContainsString('alt="'.$name.'"', $html, $key);
            $this->assertStringContainsString($legalName, $html, $key);
            $this->assertStringContainsString('e-mail automático', $html, $key);
            $this->assertStringNotContainsString('<svg', $html, $key);
            $this->assertStringNotContainsString('<script', $html, $key);

            $this->assertStringStartsWith($name."\n", $text, "{$key}: cabeçalho do texto");
            $this->assertStringContainsString($legalName."\n", $text, "{$key}: rodapé do texto");
            $this->assertStringNotContainsString('&amp;', $text, $key);
            $this->assertStringNotContainsString('<', $text, "{$key}: HTML no texto");

            foreach (self::CRITICAL[$key] as $needle) {
                $this->assertStringContainsString($needle, html_entity_decode($html), "{$key}: HTML sem «{$needle}»");
                $this->assertStringContainsString($needle, $text, "{$key}: texto sem «{$needle}»");
            }
        }
    }
}
