<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Models\Company;
use App\Models\User;
use App\Support\WorkspaceManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Revisão externa da PASSEG removida em 04/12/2026: a área /revisao e o cadastro de revisores não existem mais, e as
 * contas de revisor que ficaram no banco não entram (mensagem clara, sem 500, sem cair em outra área e sem mudar a conta).
 */
class Nr1ExternalReviewRemovedTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Senha-Forte-123';

    private function reviewer(): User
    {
        return User::factory()->externalReviewer()->create(['password' => bcrypt(self::PASSWORD), 'email' => 'revisora@org.test']);
    }

    public function test_the_review_area_and_the_reviewers_admin_return_404(): void
    {
        foreach (['external-review.index', 'external-review.show', 'external-review.approve', 'external-review.request-changes', 'admin.external-reviewers.index', 'admin.external-reviewers.store'] as $name) {
            $this->assertFalse(Route::has($name), "{$name} ainda existe");
        }

        $admin = User::factory()->superAdmin()->create();
        $reviewer = $this->reviewer();

        // Sem login, com o Admin Talents e com a conta antiga de revisor: nada responde.
        $this->get('/revisao')->assertNotFound();
        $this->get('/revisao/documentos/1')->assertNotFound();
        $this->actingAs($admin)->get('/revisao')->assertNotFound();
        $this->actingAsMfa($admin)->get('/admin/revisores-externos')->assertNotFound();
        $this->actingAsMfa($admin)->post('/admin/revisores-externos', ['name' => 'X', 'email' => 'x@org.test'])->assertNotFound();
        $this->actingAs($reviewer)->get('/revisao')->assertNotFound();
    }

    public function test_an_existing_reviewer_cannot_log_in_and_gets_a_clear_message_without_changing_the_account(): void
    {
        $reviewer = $this->reviewer();
        $user = DB::table('users')->where('id', $reviewer->id)->first();
        $workspaces = DB::table('user_workspaces')->where('user_id', $reviewer->id)->get();
        $this->assertSame(WorkspaceType::ExternalReview->value, $workspaces->sole()->workspace_type);

        $this->from(route('login'))
            ->post(route('login'), ['email' => $reviewer->email, 'password' => self::PASSWORD, 'remember' => '1'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => WorkspaceManager::EXTERNAL_REVIEW_UNAVAILABLE]);
        $this->assertGuest();
        $this->assertStringContainsString('Acesso não disponível', WorkspaceManager::EXTERNAL_REVIEW_UNAVAILABLE);

        // A conta e o vínculo ficam exatamente como estavam (nem o remember_token muda).
        $this->assertEquals($user, DB::table('users')->where('id', $reviewer->id)->first());
        $this->assertEquals($workspaces, DB::table('user_workspaces')->where('user_id', $reviewer->id)->get());
        $this->assertSame(UserRole::ExternalReviewer, $reviewer->fresh()->role);

        // Senha errada: a mensagem genérica de sempre (não revela que a conta é de revisor).
        $this->from(route('login'))
            ->post(route('login'), ['email' => $reviewer->email, 'password' => 'errada-123'])
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);
        $this->assertGuest();
    }

    public function test_the_reviewer_is_also_refused_by_the_company_portal(): void
    {
        $reviewer = $this->reviewer();
        Company::query()->create(['name' => 'Empresa Portal', 'is_active' => true, 'portal_enabled' => true, 'portal_slug' => 'empresa-portal']);

        $this->from('/entrar/empresa-portal')
            ->post('/entrar/empresa-portal', ['email' => $reviewer->email, 'password' => self::PASSWORD])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_an_old_reviewer_session_does_not_fall_into_another_area_nor_breaks(): void
    {
        $reviewer = $this->reviewer();

        // A landing (/) é pública e abre para qualquer um; as áreas com login não.
        foreach (['/admin', '/client/dashboard', '/nr1', '/nr1/parecer', '/workspaces/selecionar'] as $url) {
            $status = $this->actingAs($reviewer)->get($url)->getStatusCode();
            $this->assertNotSame(500, $status, "{$url} deu erro 500");
            $this->assertNotSame(200, $status, "{$url} abriu para a conta de revisor");
        }
        $this->assertNull(app(WorkspaceManager::class)->activeWorkspacesFor($reviewer)->first());
    }

    public function test_a_person_with_a_company_access_and_an_old_reviewer_link_logs_in_to_the_company(): void
    {
        $company = Company::query()->create(['name' => 'Empresa', 'is_active' => true]);
        $user = User::factory()->companyAdmin($company->id)->create(['password' => bcrypt(self::PASSWORD)]);
        DB::table('user_workspaces')->insert([
            'user_id' => $user->id, 'workspace_type' => WorkspaceType::ExternalReview->value, 'role' => UserRole::ExternalReviewer->value,
            'is_owner' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Só o vínculo da empresa conta: entra direto no portal, sem tela de escolha de ambiente.
        $this->post(route('login'), ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('client.dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }
}
