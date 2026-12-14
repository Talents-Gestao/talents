<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

class AuthBrandByTenantTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    public function test_login_uses_the_talents_brand(): void
    {
        $response = $this->get('/login')->assertOk();

        $response->assertInertia(fn (Assert $page) => $page->component('Auth/Login')->where('tenant.is_default', true));
        $head = $this->visibleHead($response->getContent());
        $this->assertStringContainsString('Talents Gestão de Pessoas', $head);
        $this->assertStringContainsString('/landing/favicon.svg', $head);
    }

    public function test_passeg_auth_pages_use_the_passeg_brand_and_nothing_from_talents(): void
    {
        foreach (['/passeg/login', '/passeg/forgot-password', '/passeg/reset-password/abc'] as $url) {
            $response = $this->get($url)->assertOk();

            $response->assertInertia(fn (Assert $page) => $page
                ->where('tenant.is_default', false)
                ->where('tenant.name', 'PASSEG')
                ->where('tenant.primary_color', '#1B2A4A')
                ->where('tenant.secondary_color', '#93C983')
                ->where('tenant.logo_url', fn (string $logo) => str_contains($logo, 'brands/passeg/')));

            $head = $this->visibleHead($response->getContent());
            $this->assertStringContainsString('PASSEG', $head, $url);
            $this->assertStringNotContainsStringIgnoringCase('talents', $head, $url);
            $this->assertStringNotContainsString('/landing/', $head, $url);
            $this->assertStringNotContainsString('images/logo.png', $head, $url);
        }
    }

    /** O <head> sem scripts (rotas do Ziggy) nem estilos (nomes das variáveis CSS). */
    private function visibleHead(string $html): string
    {
        preg_match('/<head>.*<\/head>/s', $html, $head);

        return (string) preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $head[0] ?? '');
    }
}
