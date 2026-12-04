<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminUserFunctionLabelTest extends TestCase
{
    use RefreshDatabase;

    /** A Equipe lista todo Admin Talents, sem distinguir «proprietário»: o campo is_owner não sai mais no payload. */
    public function test_users_index_lists_every_admin_talents_without_owner_flag(): void
    {
        $this->withoutVite();

        $owner = User::factory()->superAdmin()->create(['is_owner' => true]);
        User::factory()->superAdmin()->create(['email' => 'full@talents.test']);
        User::factory()->superAdmin()->create(['email' => 'team@talents.test']);

        $this->actingAs($owner)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->has('users', 3)
                ->where('users', fn ($users) => collect($users)->every(fn ($u) => ! array_key_exists('is_owner', (array) $u))),
            );
    }

    /** Sem «proprietário»: qualquer Admin Talents remove outro; ninguém remove a si mesmo. */
    public function test_any_admin_talents_can_remove_another_but_not_itself(): void
    {
        $owner = User::factory()->superAdmin()->create(['is_owner' => true]);
        $admin = User::factory()->superAdmin()->create(['is_owner' => false]);

        $this->actingAs($admin)->delete(route('admin.users.destroy', $admin))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('error');
        $this->assertNotNull($admin->fresh()->talentsWorkspace());

        $this->actingAs($admin)->delete(route('admin.users.destroy', $owner))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');
        $this->assertNull($owner->fresh());
    }

    public function test_admin_talents_cannot_deactivate_own_account(): void
    {
        $admin = User::factory()->superAdmin()->create();
        User::factory()->superAdmin()->create();

        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'is_active' => false,
        ])->assertSessionHasErrors('is_active');

        $this->assertTrue((bool) $admin->fresh()->is_active);
    }
}
