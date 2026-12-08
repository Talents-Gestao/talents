<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Models\User;
use App\Models\UserMfaCredential;
use App\Models\UserWorkspace;
use App\Support\WorkspaceManager;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            if ($user->workspaces()->exists()) {
                return;
            }

            if ($user->role === UserRole::SuperAdmin) {
                return;
            }

            if ($user->company_id) {
                UserWorkspace::create([
                    'user_id' => $user->id,
                    'workspace_type' => WorkspaceType::Company,
                    'company_id' => $user->company_id,
                    'role' => $user->role,
                    'is_owner' => false,
                    'is_active' => (bool) $user->is_active,
                ]);
            }

            app(WorkspaceManager::class)->syncLegacyUserColumns($user);
        });
    }

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'password_set_at' => now(),
            'remember_token' => Str::random(10),
            'role' => UserRole::CompanyUser,
            'company_id' => null,
            'is_active' => true,
            'is_commercial' => false,
            'is_owner' => false,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Admin Talents gravado com a coluna legada `is_owner` ligada. Hoje equivale a superAdmin(): todo Admin Talents tem
     * acesso total e a coluna não decide mais nada. Mantido para os testes que já o usam.
     */
    public function talentsOwner(): static
    {
        return $this->state(fn (array $attributes) => ['is_owner' => true])->superAdmin();
    }

    public function superAdmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::SuperAdmin,
            'company_id' => null,
        ])->afterCreating(function (User $user): void {
            if ($user->workspaces()->where('workspace_type', WorkspaceType::Talents)->exists()) {
                return;
            }

            $workspace = UserWorkspace::create([
                'user_id' => $user->id,
                'workspace_type' => WorkspaceType::Talents,
                'company_id' => null,
                'role' => UserRole::SuperAdmin,
                'is_owner' => (bool) $user->is_owner,
                'is_active' => (bool) $user->is_active,
            ]);

            app(WorkspaceManager::class)->syncLegacyUserColumns($user);
        });
    }

    public function companyAdmin(?int $companyId = null): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::CompanyAdmin,
            'company_id' => $companyId,
        ])->afterCreating(function (User $user) use ($companyId): void {
            $companyId ??= $user->company_id;

            if (! $companyId || $user->workspaces()
                ->where('workspace_type', WorkspaceType::Company)
                ->where('company_id', $companyId)
                ->exists()) {
                return;
            }

            UserWorkspace::create([
                'user_id' => $user->id,
                'workspace_type' => WorkspaceType::Company,
                'company_id' => $companyId,
                'role' => UserRole::CompanyAdmin,
                'is_owner' => false,
                'is_active' => (bool) $user->is_active,
            ]);

            app(WorkspaceManager::class)->syncLegacyUserColumns($user);
        });
    }

    public function companyUser(?int $companyId = null): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::CompanyUser,
            'company_id' => $companyId,
        ])->afterCreating(function (User $user) use ($companyId): void {
            $companyId ??= $user->company_id;

            if (! $companyId || $user->workspaces()
                ->where('workspace_type', WorkspaceType::Company)
                ->where('company_id', $companyId)
                ->exists()) {
                return;
            }

            UserWorkspace::create([
                'user_id' => $user->id,
                'workspace_type' => WorkspaceType::Company,
                'company_id' => $companyId,
                'role' => UserRole::CompanyUser,
                'is_owner' => false,
                'is_active' => (bool) $user->is_active,
            ]);

            app(WorkspaceManager::class)->syncLegacyUserColumns($user);
        });
    }

    /**
     * Conta antiga de revisor externo (fluxo removido em 04/12/2026): só para os testes que garantem que ela não entra em
     * nada. Sem organização aprovadora, que o código não grava mais.
     */
    public function externalReviewer(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::ExternalReviewer,
            'company_id' => null,
        ])->afterCreating(function (User $user): void {
            UserWorkspace::create([
                'user_id' => $user->id,
                'workspace_type' => WorkspaceType::ExternalReview,
                'company_id' => null,
                'role' => UserRole::ExternalReviewer,
                'is_owner' => false,
                'is_active' => (bool) $user->is_active,
            ]);

            app(WorkspaceManager::class)->syncLegacyUserColumns($user);
        });
    }

    /**
     * Usuário com verificação em duas etapas ATIVA (segredo confirmado). Não muda o padrão da fábrica; a sessão verificada
     * vem de `actingAsMfa()` nos testes.
     */
    public function mfaVerified(): static
    {
        return $this->afterCreating(function (User $user): void {
            $credential = new UserMfaCredential(['user_id' => $user->id, 'confirmed_at' => now()]);
            $credential->setPlainSecret((new Google2FA)->generateSecretKey(32));
            $credential->save();
        });
    }

    public function pendingRegistration(): static
    {
        return $this->state(fn (array $attributes) => [
            'password_set_at' => null,
        ]);
    }
}
