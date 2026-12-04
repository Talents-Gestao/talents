<?php

namespace Tests\Feature\Auth;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->superAdmin()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('admin.dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_authenticate(): void
    {
        $user = User::factory()->create([
            'is_active' => false,
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_active' => false]);
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    /**
     * «Sair» da barra lateral da área do cliente (ClientLayout) faz POST /logout. Os dois perfis da empresa saem do
     * painel, voltam à página inicial e, a partir daí, o portal pede login de novo.
     */
    public function test_company_profiles_logout_from_the_client_dashboard(): void
    {
        $this->withoutVite();
        $company = Company::query()->create(['name' => 'Empresa Cliente', 'is_active' => true]);

        foreach ([
            User::factory()->companyAdmin($company->id)->create(),
            User::factory()->companyUser($company->id)->create(),
        ] as $user) {
            $this->actingAs($user)
                ->get(route('client.dashboard'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Client/Dashboard')
                    ->where('auth.user.id', $user->id));

            $this->post(route('logout'))->assertRedirect('/');
            $this->assertGuest();

            $this->get(route('client.dashboard'))->assertRedirect(route('login'));
        }
    }
}
