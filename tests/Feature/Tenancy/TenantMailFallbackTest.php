<?php

namespace Tests\Feature\Tenancy;

use App\Models\MailSetting;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Inquilino sem SMTP próprio envia pelo SMTP do principal (Talents); com SMTP próprio usa o seu; sem nenhum, .env.
 */
class TenantMailFallbackTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private function talentsSmtp(): MailSetting
    {
        return MailSetting::query()->create([
            'host' => 'smtp.talents.test', 'port' => 587, 'encryption' => 'tls',
            'username' => 'talents-user', 'password' => 'segredo-da-talents',
            'from_address' => 'envio@talents.test', 'from_name' => 'Talents Envio', 'is_enabled' => true,
        ]);
    }

    /** @return array<string, mixed> */
    private function mailConfigInPasseg(): array
    {
        return $this->inPasseg(fn () => [
            'default' => config('mail.default'),
            'host' => config('mail.mailers.smtp.host'),
            'username' => config('mail.mailers.smtp.username'),
            'password' => config('mail.mailers.smtp.password'),
            'from' => config('mail.from.address'),
        ]);
    }

    public function test_passeg_without_own_smtp_uses_the_talents_smtp(): void
    {
        $this->talentsSmtp();

        $mail = $this->mailConfigInPasseg();

        $this->assertSame('smtp', $mail['default']);
        $this->assertSame('smtp.talents.test', $mail['host']);
        $this->assertSame('talents-user', $mail['username']);
        $this->assertSame('segredo-da-talents', $mail['password']);
        $this->assertSame('envio@talents.test', $mail['from']);
    }

    public function test_the_talents_password_stays_encrypted_in_the_database(): void
    {
        $this->talentsSmtp();
        $this->mailConfigInPasseg();

        $raw = MailSetting::withoutTenantScope()->where('tenant_key', 'talents')->toBase()->value('password'); // sem o cast: o que está gravado
        $this->assertNotSame('segredo-da-talents', $raw);
        $this->assertStringNotContainsString('segredo-da-talents', (string) $raw);
        // O fallback só lê: nada é gravado para a PASSEG.
        $this->assertSame(0, MailSetting::withoutTenantScope()->where('tenant_key', 'passeg')->count());
    }

    public function test_passeg_with_its_own_smtp_uses_its_own(): void
    {
        $this->talentsSmtp();
        $this->inPasseg(fn () => MailSetting::query()->create([
            'host' => 'smtp.passeg.test', 'port' => 465, 'encryption' => 'ssl',
            'username' => 'passeg-user', 'password' => 'segredo-da-passeg',
            'from_address' => 'envio@passeg.test', 'is_enabled' => true,
        ]));

        $mail = $this->mailConfigInPasseg();

        $this->assertSame('smtp.passeg.test', $mail['host']);
        $this->assertSame('passeg-user', $mail['username']);
        $this->assertSame('segredo-da-passeg', $mail['password']);
        $this->assertSame('envio@passeg.test', $mail['from']);
    }

    public function test_without_any_smtp_falls_back_to_the_env_mailer(): void
    {
        $mail = $this->mailConfigInPasseg();

        $this->assertSame('array', $mail['default']);
        $this->assertNotSame('smtp.talents.test', $mail['host']);
    }

    public function test_disabled_talents_smtp_is_not_used_by_passeg(): void
    {
        $this->talentsSmtp()->update(['is_enabled' => false]);

        $this->assertSame('array', $this->mailConfigInPasseg()['default']);
    }

    public function test_configured_from_address_of_the_tenant_wins_over_the_talents_one(): void
    {
        $this->talentsSmtp();
        config(['tenants.tenants.passeg.mail.from_address' => 'nao-responda@passeg.test']);

        $this->assertSame('nao-responda@passeg.test', $this->mailConfigInPasseg()['from']);
    }

    public function test_leaving_passeg_restores_the_talents_own_config(): void
    {
        $this->talentsSmtp();
        $this->mailConfigInPasseg();

        $this->assertSame('envio@talents.test', config('mail.from.address'));
        $this->assertSame('talents', app(TenantManager::class)->current()->key);
    }
}
