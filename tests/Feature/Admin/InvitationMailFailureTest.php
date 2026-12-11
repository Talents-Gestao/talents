<?php

namespace Tests\Feature\Admin;

use App\Enums\LandingInterestSource;
use App\Models\Company;
use App\Models\LandingInterestSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

/**
 * Falha no envio do convite do administrador (cadastro da empresa, conversão do lead e «Reenviar convite"): a tela
 * mostra uma mensagem amigável, sem o texto técnico da exceção, e nenhum link de convite fica valendo sem ter saído.
 */
class InvitationMailFailureTest extends TestCase
{
    use RefreshDatabase;

    private const TECHNICAL = 'Connection could not be established with host smtp.segredo.interno:587';

    private bool $failMail = false;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Event::listen(MessageSending::class, function (): void {
            if ($this->failMail) {
                throw new TransportException(self::TECHNICAL);
            }
        });
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
    }

    public function test_company_creation_with_mail_failure_shows_a_friendly_message_and_leaves_no_token(): void
    {
        $this->failMail = true;

        $response = $this->actingAsMfa($this->owner)->post(route('admin.companies.store'), [
            'name' => 'Nova', 'contact_email' => 'contato@nova.test', 'is_active' => true, 'modules' => ['nr1' => true],
        ]);

        $company = Company::query()->where('name', 'Nova')->firstOrFail();
        $response->assertRedirect(route('admin.companies.show', $company))
            ->assertSessionHas('success', 'Empresa criada. Empresa e administrador criados, mas o e-mail de convite não pôde ser enviado. Verifique o SMTP em Configurações e use «Reenviar convite».');
        $this->assertNoTechnicalDetail();
        $this->assertNotNull($company->registrationAdmin(), 'A empresa e o administrador continuam criados.');
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_lead_conversion_with_mail_failure_shows_a_friendly_message_and_leaves_no_token(): void
    {
        $lead = LandingInterestSubmission::query()->create([
            'name' => 'Maria', 'email' => 'maria@lead.test', 'phone' => '(11) 90000-0000', 'company' => 'Empresa Lead',
            'message' => 'Quer NR-1', 'source' => LandingInterestSource::Phone,
        ]);
        $this->failMail = true;

        $this->actingAsMfa($this->owner)->post(route('admin.landing-interest.convert', $lead))
            ->assertSessionHas('success', 'Lead convertido: empresa «Empresa Lead» criada. O e-mail de convite não pôde ser enviado; reenvie em Acessos da empresa.');
        $this->assertNoTechnicalDetail();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_resend_with_mail_failure_shows_a_friendly_message_and_leaves_no_token(): void
    {
        $this->actingAsMfa($this->owner)->post(route('admin.companies.store'), [
            'name' => 'Nova', 'contact_email' => 'contato@nova.test', 'is_active' => true, 'modules' => ['nr1' => true],
        ]);
        $company = Company::query()->where('name', 'Nova')->firstOrFail();
        $this->assertDatabaseCount('password_reset_tokens', 1);
        $this->failMail = true;

        $this->actingAsMfa($this->owner)->from(route('admin.companies.show', $company))
            ->post(route('admin.companies.resend-invitation', $company))
            ->assertRedirect(route('admin.companies.show', $company))
            ->assertSessionHas('error', 'Não foi possível reenviar o convite agora. Verifique o SMTP em Configurações e tente de novo.')
            ->assertSessionMissing('success');
        $this->assertNoTechnicalDetail();
        // O token novo, que não saiu, foi apagado (o do envio anterior já tinha sido trocado por ele).
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    private function assertNoTechnicalDetail(): void
    {
        foreach (['success', 'error', 'warning'] as $key) {
            $this->assertStringNotContainsString('smtp.segredo', (string) session($key));
            $this->assertStringNotContainsString('Erro:', (string) session($key));
        }
    }
}
