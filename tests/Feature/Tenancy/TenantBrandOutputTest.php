<?php

namespace Tests\Feature\Tenancy;

use App\Mail\UserInvitationMail;
use App\Models\Company;
use App\Models\TenantBrandSetting;
use App\Models\User;
use App\Support\TalentsLogoDataUri;
use App\Tenancy\TenantBrand;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mime\Email;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Fase E: e-mails e documentos com a marca do inquilino (nome, logo, cores, remetente e links /passeg) e a tela de
 * marca do Owner. Na Talents nada muda: a marca é a do config, a tabela de marca não é lida e a tela não existe.
 */
class TenantBrandOutputTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    /** @var list<Email> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Tela de marca e registro do Owner: o mecanismo vale para inquilino com Configuração. A PASSEG hoje não tem
        // (marca só pelo config; PassegAdminModulesTest), então aqui ela ganha Configuração.
        config(['tenants.tenants.passeg.allowed_modules' => ['nr1', 'companies', 'settings']]);

        Event::listen(MessageSending::class, fn (MessageSending $event) => $this->sent[] = $event->message);
    }

    protected function tearDown(): void
    {
        $this->inPasseg(fn () => Storage::disk('public')->deleteDirectory('brand'));

        parent::tearDown();
    }

    public function test_passeg_email_has_the_brand_name_colors_and_links_and_no_talents(): void
    {
        [$html, $palette] = $this->inPasseg(function () {
            $company = Company::query()->create(['name' => 'Cliente PASSEG', 'is_active' => true]);
            $user = User::factory()->companyAdmin($company->id)->create(['company_id' => $company->id]);

            return [(new UserInvitationMail($user, $company, url('/reset-password/abc')))->render(), TenantBrand::palette()];
        });

        $this->assertStringContainsString('PASSEG', $html);
        $this->assertStringContainsString('/passeg/login', $html);
        $this->assertStringContainsString('/passeg/reset-password/abc', $html);
        $this->assertStringContainsString($palette['primary'], $html);
        $this->assertNotSame('#632a7e', $palette['primary']);
        $this->assertStringNotContainsString('Talents', $html);
        $this->assertStringNotContainsString('talentsgestao', $html);
        $this->assertStringNotContainsString('images/logo.png', $html);
        // Sem logo enviado pelo Owner: o PNG de e-mail da PASSEG (logo original) sobre a barra clara.
        $this->assertStringContainsString('/mail/passeg.png', $html);
        $this->assertStringContainsString('bgcolor="#F4F6FA"', $html);
    }

    public function test_passeg_sender_uses_the_tenant_sender_name_then_the_configured_sender_and_reply_to(): void
    {
        $this->inPasseg(fn () => Mail::to('alguem@cliente.test')->send(new UserInvitationMail(
            User::factory()->create(), null, url('/x'),
        )));
        // Sem nome na Marca: o de tenants.passeg.mail.from_name.
        $this->assertSame('PASSEG - NR-1', $this->lastEmail()->getFrom()[0]->getName());

        $this->inPasseg(fn () => TenantBrandSetting::query()->create([
            'name' => 'PASSEG', 'primary_color' => '#1b2a4a', 'mail_from_name' => 'PASSEG Saúde', 'reply_to_email' => 'contato@passeg.test',
        ]));
        $this->inPasseg(fn () => Mail::to('alguem@cliente.test')->send(new UserInvitationMail(
            User::factory()->create(), null, url('/x'),
        )));

        $email = $this->lastEmail();
        $this->assertSame('PASSEG Saúde', $email->getFrom()[0]->getName());
        $this->assertSame('contato@passeg.test', $email->getReplyTo()[0]->getAddress());

        // De volta à Talents: remetente e resposta de sempre.
        Mail::to('alguem@cliente.test')->send(new UserInvitationMail(User::factory()->create(), null, url('/x')));
        $email = $this->lastEmail();
        $this->assertSame(config('mail.from.name'), $email->getFrom()[0]->getName());
        $this->assertNotSame('PASSEG Saúde', $email->getFrom()[0]->getName());
        $this->assertSame([], $email->getReplyTo());
    }

    public function test_owner_uploads_the_logo_and_documents_and_emails_use_it(): void
    {
        $owner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        $this->actingAsMfa($owner)->post('/passeg/admin/settings/marca', [
            'name' => 'PASSEG',
            'legal_name' => 'PASSEG Segurança e Medicina do Trabalho',
            'primary_color' => '#1B2A4A',
            'secondary_color' => '#93C983',
            'logo' => UploadedFile::fake()->image('logo.png', 240, 90),
        ])->assertRedirect();

        [$row, $logoUri, $emailHtml, $pdfHtml] = $this->inPasseg(function () {
            $user = User::factory()->create();

            return [
                TenantBrandSetting::query()->firstOrFail(),
                TalentsLogoDataUri::get(),
                (new UserInvitationMail($user, null, url('/x')))->render(),
                $this->questionnaireHtml(),
            ];
        });

        $this->assertSame('#1b2a4a', $row->primary_color);
        $this->assertNotNull($row->logo_path);
        $this->assertStringStartsWith('data:image/png;base64,', (string) $logoUri);
        $this->assertStringContainsString('/storage/tenants/passeg/brand/', $emailHtml);
        $this->assertStringContainsString('<img src="'.$logoUri.'" alt="PASSEG">', $pdfHtml);
        $this->assertStringContainsString('Instrumento PASSEG NR-1', $pdfHtml);
        $this->assertStringNotContainsString('Talents', $pdfHtml);

        // A Talents continua com o logo dela, sem ler a marca da PASSEG.
        $this->assertNotSame($logoUri, TalentsLogoDataUri::get());

        // Remover o logo: volta ao logo padrão da PASSEG (public/brands/passeg/logo.png).
        $this->actingAsMfa($owner)->post('/passeg/admin/settings/marca', [
            'name' => 'PASSEG', 'primary_color' => '#1B2A4A', 'remove_logo' => true,
        ])->assertRedirect();
        $this->inPasseg(function () use ($row, $logoUri) {
            $default = TenantBrand::logoDataUri();
            $this->assertStringStartsWith('data:image/png;base64,', (string) $default);
            $this->assertNotSame($logoUri, $default);
            $this->assertStringEndsWith('/brands/passeg/logo.png', (string) TenantBrand::current()['logo_url']);
            $this->assertFalse(Storage::disk('public')->exists($row->logo_path));
        });
    }

    public function test_pdf_without_logo_or_with_a_missing_file_shows_the_name_and_renders(): void
    {
        // Sem logo nenhum (nem o padrão): o PDF mostra o nome.
        config(['tenants.tenants.passeg.brand.logo' => null]);

        foreach ([null, 'brand/nao-existe.png'] as $logoPath) {
            $html = $this->inPasseg(function () use ($logoPath) {
                TenantBrandSetting::query()->delete();
                TenantBrandSetting::query()->create(['name' => 'PASSEG', 'primary_color' => '#1b2a4a', 'logo_path' => $logoPath]);
                $html = $this->questionnaireHtml();
                $this->assertNotSame('', Pdf::loadHTML($html)->output());

                return $html;
            });

            $this->assertStringNotContainsString('<img', $html);
            $this->assertStringContainsString('>PASSEG</span>', $html);
            $this->assertStringNotContainsString('#4a2070', $html);
        }
    }

    public function test_owner_sees_and_validates_the_brand_screen_only_in_the_tenant(): void
    {
        $passegOwner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        $this->actingAsMfa($passegOwner)->get('/passeg/admin/settings?tab=marca')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('brandSettings.name', 'PASSEG')
                ->where('brandSettings.primary_color', '#1B2A4A')
                ->where('brandSettings.secondary_color', '#93C983')
                ->where('brandSettings.logo_url', fn ($url) => str_ends_with((string) $url, '/brands/passeg/logo.png'))
                ->where('brandSettings.has_uploaded_logo', false));

        $this->actingAsMfa($passegOwner)->postJson('/passeg/admin/settings/marca', [
            'name' => '', 'primary_color' => 'azul', 'reply_to_email' => 'x',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'primary_color', 'reply_to_email']);
        $this->inPasseg(fn () => $this->assertSame(0, TenantBrandSetting::query()->count()));

        // Talents: sem tela de marca e a rota não existe para ela.
        $talentsOwner = User::factory()->talentsOwner()->mfaVerified()->create();
        $this->actingAsMfa($talentsOwner)->get('/admin/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('brandSettings', null));
        $this->actingAsMfa($talentsOwner)->post('/admin/settings/marca', ['name' => 'X', 'primary_color' => '#000000'])->assertNotFound();
    }

    public function test_talents_never_reads_the_brand_table(): void
    {
        TenantBrandSetting::query()->create(['name' => 'Outra Marca', 'primary_color' => '#000000', 'mail_from_name' => 'Outra']);
        TenantBrand::forgetCache();

        $brand = TenantBrand::current();
        $this->assertSame('Talents', $brand['name']);
        $this->assertSame('#632a7e', TenantBrand::palette()['primary']);
        $this->assertSame('#4a2070', TenantBrand::documentColors()['4a2070']);
        $this->assertSame(['from_name' => null, 'reply_to' => null], TenantBrand::mailIdentity());
    }

    public function test_passeg_brand_is_not_visible_to_non_owner_team_members(): void
    {
        $member = $this->inPasseg(fn () => User::factory()->superAdmin()->mfaVerified()->create());

        $this->actingAsMfa($member)->post('/passeg/admin/settings/marca', ['name' => 'X', 'primary_color' => '#000000'])->assertForbidden();
    }

    private function questionnaireHtml(): string
    {
        return view('psychosocial.questionnaire', [
            'title' => 'Questionário NR-1',
            'versionLabel' => 'v1',
            'dimensions' => [],
            'total' => 0,
            'scales' => [],
            'logoBase64' => TalentsLogoDataUri::get(),
        ])->render();
    }

    private function lastEmail(): Email
    {
        $this->assertNotEmpty($this->sent);

        return end($this->sent);
    }
}
