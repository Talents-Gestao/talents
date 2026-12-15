<?php

declare(strict_types=1);

namespace App\Support\Perception;

use App\Models\Company;
use App\Models\PerceptionEmployeeLink;
use App\Models\PerceptionEmployeeResponse;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Link dos colaboradores (PRD 7.14): um por empresa, liberado quando o primeiro company_admin conclui o
 * questionário do empresário. Leva ao vídeo do colaborador e à pesquisa NR-1 da campanha ativa. O token sai uma vez na URL; o banco busca pelo hash. Desativar derruba o link;
 * regerar troca o token (o antigo deixa de funcionar) e reativa.
 */
final class PerceptionEmployeeLinks
{
    public function forCompany(Company $company): ?PerceptionEmployeeLink
    {
        return PerceptionEmployeeLink::query()->where('company_id', $company->id)->first();
    }

    /** Libera o link da empresa (idempotente: se já existe, devolve o existente). */
    public function release(Company $company, User $by): PerceptionEmployeeLink
    {
        $existing = $this->forCompany($company);
        if ($existing !== null) {
            return $existing;
        }

        $token = self::newToken();

        try {
            // Ponto de salvamento: dois company_admin concluindo juntos não derrubam a transação de quem chama.
            return DB::transaction(fn () => PerceptionEmployeeLink::query()->create([
                'company_id' => $company->id,
                'token_hash' => PerceptionEmployeeLink::hashToken($token),
                'token_encrypted' => $token,
                'active' => true,
                'released_at' => now(),
                'released_by' => $by->id,
            ]));
        } catch (UniqueConstraintViolationException) {
            return PerceptionEmployeeLink::query()->where('company_id', $company->id)->firstOrFail();
        }
    }

    public function regenerate(PerceptionEmployeeLink $link): PerceptionEmployeeLink
    {
        $token = self::newToken();
        $link->update([
            'token_hash' => PerceptionEmployeeLink::hashToken($token),
            'token_encrypted' => $token,
            'active' => true,
            'regenerated_at' => now(),
        ]);

        return $link;
    }

    public function deactivate(PerceptionEmployeeLink $link): void
    {
        $link->update(['active' => false]);
    }

    /** Link ativo pelo token, no inquilino corrente (o filtro do inquilino faz o token do outro lado não ser achado). */
    public function findActive(string $token): ?PerceptionEmployeeLink
    {
        $link = PerceptionEmployeeLink::query()
            ->where('token_hash', PerceptionEmployeeLink::hashToken($token))
            ->where('active', true)
            ->with('company')
            ->first();

        return $link === null || $link->company === null || ! $link->company->is_active ? null : $link;
    }

    public function findActiveOrFail(string $token): PerceptionEmployeeLink
    {
        $link = $this->findActive($token);
        abort_if($link === null, 404);

        return $link;
    }

    public function url(PerceptionEmployeeLink $link): string
    {
        return route('perception.employee.show', ['token' => $link->token_encrypted]);
    }

    /**
     * Resumo do link para o card do portal e a tela do admin.
     *
     * @return array{released: bool, active: bool, url: string|null, released_at: string|null, released_by: string|null, regenerated_at: string|null, responses_count: int, survey_state: string, survey_title: string|null}
     */
    public function summary(Company $company): array
    {
        $link = $this->forCompany($company)?->loadMissing('releasedBy:id,name');
        $survey = app(PerceptionJourney::class)->employeeState($company);

        return [
            'released' => $link !== null,
            'active' => (bool) $link?->active,
            'url' => $link?->active ? $this->url($link) : null,
            'released_at' => $link?->released_at?->toIso8601String(),
            'released_by' => $link?->releasedBy?->name,
            'regenerated_at' => $link?->regenerated_at?->toIso8601String(),
            'responses_count' => PerceptionEmployeeResponse::query()->where('company_id', $company->id)->count(),
            // Situação da pesquisa NR-1 aberta pelo link (o card avisa antes de compartilhar quando ela não está aberta).
            'survey_state' => $survey['state'],
            'survey_title' => $survey['title'],
        ];
    }

    /** QR code (SVG) do link ativo. */
    public function qrSvg(PerceptionEmployeeLink $link): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(320, 1), new SvgImageBackEnd)))->writeString($this->url($link));
    }

    private static function newToken(): string
    {
        return Str::random(48);
    }
}
