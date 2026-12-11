<?php

namespace Tests\Feature\Tenancy;

use App\Models\Company;
use App\Models\TenantAccessAuditLog;
use App\Models\User;
use App\Support\WorkspaceManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Excluir a empresa vinculada à PASSEG (pelo CNPJ do config) desativa os logins que os Acessos dela criaram lá,
 * como faz a exclusão de um Acesso. Se a PASSEG não puder ser atualizada, nada é excluído.
 */
class CompanyDeletionPassegTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private User $owner;

    private Company $client;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenants.tenants.passeg.client_company_cnpj' => '12345678000190']);
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
        $this->client = Company::query()->create(['name' => 'PASSEG Cliente', 'cnpj' => '12.345.678/0001-90', 'is_active' => true]);
        $this->createAccess('ana@passeg.test');
        $this->createAccess('bruno@passeg.test', 'company_user');
    }

    public function test_deleting_the_linked_company_deactivates_its_passeg_logins(): void
    {
        // (O estado antes da exclusão, ativo, é conferido no teste de falha; um inPasseg() aqui, fora de requisição,
        // trocaria o session.store que o assertSessionHas lê.)
        $this->actingAsMfa($this->owner)->delete(route('admin.companies.destroy', $this->client))
            ->assertRedirect(route('admin.companies.index'))
            ->assertSessionHas('success', 'Empresa removida.');

        $this->assertModelMissing($this->client);
        $this->assertPassegActive('ana@passeg.test', false);
        $this->assertPassegActive('bruno@passeg.test', false);
        // A auditoria fica (o company_id vira nulo com a empresa), com o motivo da desativação.
        $this->assertSame(2, TenantAccessAuditLog::query()->where('action', TenantAccessAuditLog::ACTION_DEACTIVATED)->get()
            ->filter(fn (TenantAccessAuditLog $log) => ($log->details['reason'] ?? null) === 'empresa_excluida')->count());
    }

    public function test_a_passeg_failure_deletes_nothing_and_shows_a_friendly_error(): void
    {
        // A PASSEG recusa gravar (banco fora, regra quebrada…) no meio da desativação.
        User::saving(function (User $user): void {
            if ($user->tenant_key === 'passeg' && $user->email === 'bruno@passeg.test' && ! $user->is_active) {
                throw new \RuntimeException('passeg indisponível');
            }
        });

        $this->actingAsMfa($this->owner)->from(route('admin.companies.show', $this->client))
            ->delete(route('admin.companies.destroy', $this->client))
            ->assertRedirect(route('admin.companies.show', $this->client))
            ->assertSessionHas('error', fn (string $message) => ! str_contains($message, 'passeg indisponível'));

        $this->assertModelExists($this->client);
        $this->assertSame(2, User::query()->whereHas('workspaces', fn ($q) => $q->where('company_id', $this->client->id))->count());
        // Nem a primeira desativação fica feita pela metade.
        $this->assertPassegActive('ana@passeg.test', true);
        $this->assertPassegActive('bruno@passeg.test', true);
    }

    private function createAccess(string $email, string $role = 'company_admin'): void
    {
        $this->actingAsMfa($this->owner)->post(route('admin.companies.users.store', $this->client), [
            'name' => 'Pessoa', 'email' => $email, 'role' => $role, 'is_active' => true, 'permissions' => [],
        ])->assertRedirect();
    }

    private function assertPassegActive(string $email, bool $active): void
    {
        $this->inPasseg(function () use ($email, $active) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertSame($active, (bool) $user->is_active, "Login {$email} na PASSEG.");
            $this->assertSame($active, (bool) app(WorkspaceManager::class)->talentsWorkspaceFor($user)->is_active);
        });
    }
}
