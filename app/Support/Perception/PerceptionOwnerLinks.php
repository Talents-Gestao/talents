<?php

declare(strict_types=1);

namespace App\Support\Perception;

use App\Models\Company;
use App\Models\PerceptionOwnerLink;
use App\Models\PerceptionOwnerResponse;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Link do empresário (PRD 7.14): um por empresa, gerado pelo admin da Talents ou pelo company_admin. O token sai uma
 * vez na URL; o banco busca pelo hash. Desativar derruba o link; regerar troca o token (o antigo deixa de funcionar).
 * Mesma mecânica do link dos colaboradores (PerceptionEmployeeLinks), em tabela própria.
 */
final class PerceptionOwnerLinks
{
    public function forCompany(Company $company): ?PerceptionOwnerLink
    {
        return PerceptionOwnerLink::query()->where('company_id', $company->id)->first();
    }

    /** Gera o link da empresa (idempotente: se já existe, devolve o existente). */
    public function release(Company $company, User $by): PerceptionOwnerLink
    {
        $existing = $this->forCompany($company);
        if ($existing !== null) {
            return $existing;
        }

        $token = Str::random(48);

        try {
            return PerceptionOwnerLink::query()->create([
                'company_id' => $company->id,
                'token_hash' => PerceptionOwnerLink::hashToken($token),
                'token_encrypted' => $token,
                'active' => true,
                'released_at' => now(),
                'released_by' => $by->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            return PerceptionOwnerLink::query()->where('company_id', $company->id)->firstOrFail();
        }
    }

    public function regenerate(PerceptionOwnerLink $link): PerceptionOwnerLink
    {
        $token = Str::random(48);
        $link->update([
            'token_hash' => PerceptionOwnerLink::hashToken($token),
            'token_encrypted' => $token,
            'active' => true,
            'regenerated_at' => now(),
        ]);

        return $link;
    }

    public function deactivate(PerceptionOwnerLink $link): void
    {
        $link->update(['active' => false]);
    }

    /** Link ativo pelo token, no inquilino corrente (o filtro do inquilino faz o token do outro lado dar 404). */
    public function findActiveOrFail(string $token): PerceptionOwnerLink
    {
        $link = PerceptionOwnerLink::query()
            ->where('token_hash', PerceptionOwnerLink::hashToken($token))
            ->where('active', true)
            ->with('company')
            ->first();

        abort_if($link === null || $link->company === null || ! $link->company->is_active, 404);

        return $link;
    }

    public function url(PerceptionOwnerLink $link): string
    {
        return route('perception.owner.show', ['token' => $link->token_encrypted]);
    }

    /**
     * Resumo do link para o card do portal e a tela do admin.
     *
     * @return array{released: bool, active: bool, url: string|null, released_at: string|null, released_by: string|null, regenerated_at: string|null, responses_count: int, months_answered: int, campaign: array{title: string|null, active_count: int}}
     */
    public function summary(Company $company): array
    {
        $link = $this->forCompany($company)?->loadMissing('releasedBy:id,name');
        $journey = app(PerceptionJourney::class);

        return [
            'released' => $link !== null,
            'active' => (bool) $link?->active,
            'url' => $link?->active ? $this->url($link) : null,
            'released_at' => $link?->released_at?->toIso8601String(),
            'released_by' => $link?->releasedBy?->name,
            'regenerated_at' => $link?->regenerated_at?->toIso8601String(),
            'responses_count' => PerceptionOwnerResponse::query()->where('company_id', $company->id)->count(),
            'months_answered' => app(PerceptionOwnerResponses::class)->monthsAnswered($company),
            'campaign' => [
                'title' => $journey->activeSurvey($company)?->title,
                'active_count' => $journey->activeCount($company),
            ],
        ];
    }

    /** QR code (SVG) do link ativo. */
    public function qrSvg(PerceptionOwnerLink $link): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(320, 1), new SvgImageBackEnd)))->writeString($this->url($link));
    }
}
