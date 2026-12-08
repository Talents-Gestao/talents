<?php

declare(strict_types=1);

namespace App\Support\Perception;

use App\Models\Company;
use App\Models\PerceptionOnboardingResponse;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Fluxo de boas-vindas do empresário (PRD 7.14): modal com vídeo + questionário no primeiro login de quem
 * administra (admins do /admin e company_admin; company_user não), até salvar as respostas. Concluir como
 * company_admin libera o link dos colaboradores da empresa do workspace ativo.
 */
final class PerceptionWelcome
{
    public function __construct(private readonly PerceptionEmployeeLinks $links) {}

    /** Perfil que vê o fluxo do empresário, no workspace ativo. */
    public function eligible(User $user): bool
    {
        if ($user->activeWorkspace() === null || ! $user->isActive()) {
            return false;
        }

        return $user->isSuperAdmin() || ($user->isCompanyAdmin() && $user->contextCompanyId() !== null);
    }

    public function completed(User $user): bool
    {
        return PerceptionOnboardingResponse::query()->where('user_id', $user->id)->exists();
    }

    public function needsFlow(User $user): bool
    {
        return $this->eligible($user) && ! $this->completed($user);
    }

    /**
     * Prop do modal (null quando não precisa).
     *
     * @return array<string, mixed>|null
     */
    public function sharedPayload(?User $user): ?array
    {
        if ($user === null || ! $this->needsFlow($user)) {
            return null;
        }

        return PerceptionQuestionnaire::payload(PerceptionQuestionnaire::OWNER) + [
            'submit_url' => route('welcome.store'),
        ];
    }

    /**
     * Grava as respostas (já validadas) e, para company_admin, libera o link da empresa.
     *
     * @param  array<string, int|string>  $answers
     */
    public function complete(User $user, array $answers, bool $videoCompleted): PerceptionOnboardingResponse
    {
        $company = $user->isCompanyAdmin() ? Company::query()->find($user->contextCompanyId()) : null;

        try {
            return DB::transaction(function () use ($user, $answers, $videoCompleted, $company) {
                $response = PerceptionOnboardingResponse::query()->create([
                    'user_id' => $user->id,
                    'company_id' => $company?->id,
                    'audience' => PerceptionOnboardingResponse::AUDIENCE_OWNER,
                    'answers' => PerceptionQuestionnaire::normalize(PerceptionQuestionnaire::OWNER, $answers),
                    'video_completed' => $videoCompleted,
                    'completed_at' => now(),
                ]);

                if ($company !== null) {
                    $this->links->release($company, $user);
                }

                return $response;
            });
        } catch (UniqueConstraintViolationException) {
            // Duplo envio (duas abas): a primeira resposta vale.
            return PerceptionOnboardingResponse::query()->where('user_id', $user->id)->firstOrFail();
        }
    }
}
