<?php

declare(strict_types=1);

namespace App\Support\Perception;

use App\Models\Company;
use App\Models\PerceptionOnboardingResponse;
use App\Models\PerceptionOwnerResponse;
use App\Support\Nr1GroupPrivacy;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Respostas das 7 perguntas do empresário pelo link da empresa (PRD 7.14): uma conclusão por empresa e por mês, imposta
 * pela restrição única do banco e conferida antes de gravar.
 *
 * Regra de agregação com o modal do primeiro login (perception_onboarding_responses, uma por usuário): para a mesma
 * empresa e o mesmo mês o empresário conta UMA vez. Quando existem as duas, vale a do link (nível da empresa) e a do
 * modal não soma por cima. O modal continua gravando como sempre; só a contagem «meses respondidos» as junta.
 */
final class PerceptionOwnerResponses
{
    public const CREATED = 'created';

    public const ALREADY = 'already';

    public function answeredThisMonth(Company $company): bool
    {
        return PerceptionOwnerResponse::query()
            ->where('company_id', $company->id)
            ->where('completed_month', Nr1GroupPrivacy::month(now()))
            ->exists();
    }

    /**
     * @param  list<array{dimension: string, value: int}>  $answers  já normalizadas
     * @return self::CREATED|self::ALREADY
     */
    public function record(Company $company, array $answers, bool $videoCompleted): string
    {
        if ($this->answeredThisMonth($company)) {
            return self::ALREADY;
        }

        try {
            PerceptionOwnerResponse::query()->create([
                'company_id' => $company->id,
                'answers' => $answers,
                'video_completed' => $videoCompleted,
                'completed_month' => Nr1GroupPrivacy::month(now()),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Duas abas ao mesmo tempo: a primeira vale.
            return self::ALREADY;
        }

        return self::CREATED;
    }

    /** Meses em que o empresário da empresa respondeu (link ou modal), cada mês contado uma vez. */
    public function monthsAnswered(Company $company): int
    {
        $fromLink = PerceptionOwnerResponse::query()->where('company_id', $company->id)->pluck('completed_month');
        $fromModal = PerceptionOnboardingResponse::query()
            ->where('company_id', $company->id)
            ->pluck('completed_at')
            ->map(fn ($at) => Nr1GroupPrivacy::month($at));

        return $fromLink->merge($fromModal)->filter()->unique()->count();
    }
}
