<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/** «Meu perfil» no /passeg fica dentro do inquilino: tela, dados da marca, salvar e alterar senha. */
class PassegProfileTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private function passegOwner(): User
    {
        return $this->inPasseg(fn () => User::factory()->talentsOwner()->mfaVerified()->create());
    }

    public function test_passeg_profile_opens_inside_the_tenant_with_its_brand_and_modules(): void
    {
        $owner = $this->passegOwner();

        $this->actingAsMfa($owner)->get('/passeg/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Edit')
                ->where('tenant.is_default', false)
                ->where('tenant.base_path', '/passeg')
                ->where('tenant.name', 'PASSEG')
                ->where('tenant.menu', ['companies', 'nr1'])
                ->where('auth.user.role', 'super_admin'));
    }

    public function test_saving_profile_and_password_stays_in_passeg(): void
    {
        $owner = $this->passegOwner();

        $this->actingAsMfa($owner)->from('/passeg/profile')
            ->patch('/passeg/profile', ['name' => 'Novo Nome', 'email' => $owner->email])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/passeg/profile');

        $this->actingAsMfa($owner)->from('/passeg/profile')
            ->put('/passeg/password', [
                'current_password' => 'password',
                'password' => 'nova-senha-123',
                'password_confirmation' => 'nova-senha-123',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/passeg/profile');

        $this->assertSame('Novo Nome', $this->inPasseg(fn () => User::query()->findOrFail($owner->id)->name));
    }

    public function test_profile_route_is_prefixed_only_in_passeg(): void
    {
        $this->assertSame('/passeg/profile', $this->inPasseg(fn () => parse_url(route('profile.edit'), PHP_URL_PATH)));
        $this->assertSame('/profile', parse_url(route('profile.edit'), PHP_URL_PATH));
    }

    public function test_talents_profile_is_unchanged(): void
    {
        $owner = User::factory()->talentsOwner()->mfaVerified()->create();

        $this->actingAsMfa($owner)->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Edit')
                ->where('tenant.is_default', true));
    }
}
