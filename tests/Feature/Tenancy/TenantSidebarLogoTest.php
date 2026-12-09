<?php

namespace Tests\Feature\Tenancy;

use App\Models\TenantBrandSetting;
use App\Models\User;
use App\Tenancy\TenantBrand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Logo da barra lateral: o /passeg usa o logo real da PASSEG (padrão em public/brands/passeg, substituído pelo
 * enviado pelo Owner em Configuração › Marca); a inicial em quadrado só aparece sem nenhum logo. A Talents não muda.
 */
class TenantSidebarLogoTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    public function test_passeg_admin_uses_the_default_passeg_logo(): void
    {
        $this->assertFileExists(public_path('brands/passeg/logo.png'));
        $owner = $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());

        $this->actingAsMfa($owner)->get('/passeg/admin/companies')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenant.key', 'passeg')
                ->where('tenant.logo_url', fn ($url) => str_ends_with((string) $url, '/brands/passeg/logo.png'))
                // Sem icon.png no repositório: recolhida, a barra usa o logo inteiro contido.
                ->where('tenant.icon_url', is_file(public_path('brands/passeg/icon.png')) ? fn ($url) => str_ends_with((string) $url, '/brands/passeg/icon.png') : null));
    }

    public function test_icon_is_used_only_when_the_file_exists(): void
    {
        config(['tenants.tenants.passeg.brand.icon' => 'brands/passeg/logo.png']);
        $this->assertStringEndsWith('/brands/passeg/logo.png', (string) $this->inPasseg(fn () => TenantBrand::current()['icon_url']));

        config(['tenants.tenants.passeg.brand.icon' => 'brands/passeg/nao-existe.png']);
        $this->assertNull($this->inPasseg(fn () => TenantBrand::current()['icon_url']));
    }

    public function test_logo_uploaded_by_the_owner_replaces_the_default_and_has_no_default_icon(): void
    {
        // Logo enviado só vale em inquilino com a tela de marca (Configuração); a PASSEG hoje usa só o config.
        config(['tenants.tenants.passeg.allowed_modules' => ['nr1', 'companies', 'settings']]);
        config(['tenants.tenants.passeg.brand.icon' => 'brands/passeg/logo.png']);
        $brand = $this->inPasseg(function () {
            Storage::disk('public')->put('brand/enviado.png', 'x');
            TenantBrandSetting::query()->create(['name' => 'PASSEG', 'logo_path' => 'brand/enviado.png']);
            TenantBrand::forgetCache();

            return TenantBrand::current();
        });

        $this->assertStringContainsString('brand/enviado.png', (string) $brand['logo_url']);
        $this->assertNull($brand['icon_url']);
        $this->inPasseg(fn () => Storage::disk('public')->delete('brand/enviado.png'));
    }

    public function test_without_any_logo_the_bar_falls_back_to_the_initial(): void
    {
        config(['tenants.tenants.passeg.brand.logo' => 'brands/passeg/nao-existe.png']);
        $brand = $this->inPasseg(fn () => TenantBrand::current());
        $this->assertNull($brand['logo_url']);
        $this->assertNull($brand['icon_url']);

        // Sem logo_url, a barra fica no modo da inicial (quadrado com a cor da marca).
        $layout = (string) file_get_contents(resource_path('js/Layouts/AdminLayout.vue'));
        $mark = (string) file_get_contents(resource_path('js/Components/SidebarBrandMark.vue'));
        $this->assertStringContainsString(':wide-logo="Boolean(tenant.logo_url)"', $layout);
        $this->assertStringContainsString('brandTitle.charAt(0).toUpperCase()', $mark);
    }

    public function test_talents_brand_is_unchanged(): void
    {
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenant.key', 'talents')
                ->where('tenant.logo_url', asset('images/logo.png'))
                ->where('tenant.icon_url', null));

        $layout = (string) file_get_contents(resource_path('js/Layouts/AdminLayout.vue'));
        $this->assertStringContainsString('icon-src="/images/logo-icon.png"', $layout);
    }
}
